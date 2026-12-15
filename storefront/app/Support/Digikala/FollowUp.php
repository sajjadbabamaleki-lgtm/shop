<?php

namespace App\Support\Digikala;

use App\Models\Branch;
use App\Models\DigikalaListing;
use App\Models\DigikalaListingSize;
use App\Models\DigikalaSetting;
use App\Models\Variant;
use App\Support\Tenancy\TenantContext;

/**
 * What happens to a shoe after Digikala has it.
 *
 * A `submitted` listing waits for their review. Digikala refuses a variant on
 * a product it has not approved and says so in `global_error_message` of the
 * variant-creation form, so that message going empty *is* the approval — no
 * second endpoint has to be believed. Then one variant per size this shop
 * sells, priced by `Price::for()` and stocked from central's shelf.
 *
 * A `live` listing is kept in step: a size whose price or shelf moved since
 * it was last sent is sent again, in one batch call for price and one for
 * stock. Nothing unchanged is sent — their rate limit is per token and a
 * catalogue of two hundred shoes re-sent every quarter hour would spend it.
 * A size this shop stops selling goes to Digikala as stock 0, never deleted:
 * deleting a variant there loses its reviews and its sales history.
 */
class FollowUp
{
    public function __construct(
        private readonly Client $client,
        private readonly TenantContext $tenant,
    ) {}

    /** @return array{approved: int, synced: int, failed: int} */
    public function run(): array
    {
        $done = ['approved' => 0, 'synced' => 0, 'failed' => 0];
        $settings = DigikalaSetting::current();

        $this->tenant->forBranch(Branch::central(), function () use (&$done, $settings) {
            foreach (DigikalaListing::query()->where('status', 'submitted')->whereNotNull('dk_product_id')->get() as $listing) {
                try {
                    if ($this->approve($listing, $settings)) {
                        $done['approved']++;
                    }
                } catch (Refused $e) {
                    $listing->forceFill(['note' => $e->getMessage(), 'checked_at' => now()])->save();
                    $done['failed']++;
                }
            }

            try {
                $done['synced'] = $this->sync($settings);
            } catch (Refused) {
                $done['failed']++;
            }
        });

        return $done;
    }

    /** True when Digikala had approved the product and its sizes were created. */
    public function approve(DigikalaListing $listing, DigikalaSetting $settings): bool
    {
        $form = $this->client->get("/open-api/v1/variants/creation/{$listing->dk_product_id}");
        $listing->forceFill(['checked_at' => now()]);

        $waiting = trim((string) data_get($form, 'data.global_error_message', ''));
        if ($waiting !== '') {
            $listing->forceFill(['note' => $waiting])->save();

            return false;
        }

        $warranty = $settings->warranty_id ?: data_get($form, 'data.warranty_options.0.id');
        $theme = collect((array) data_get($form, 'data.themes', []))->firstWhere('themeType', 'sized')
            ?? collect((array) data_get($form, 'data.themes', []))->firstWhere('theme_type', 'sized');
        $sizes = $theme ? $this->sizes((int) data_get($theme, 'id'), $listing) : [];

        $product = $listing->product()->with('variants')->first();
        $missing = [];

        $shipping = 'seller';
        foreach ($product->variants as $variant) {
            /** @var Variant $variant */
            if (! $variant->isListed() || DigikalaListingSize::query()->where('variant_id', $variant->id)->exists()) {
                continue;
            }

            $sizeId = $sizes[self::sizeKey((string) $variant->size_value)] ?? null;
            if ($theme && $sizeId === null) {
                $missing[] = (string) $variant->size_value;

                continue;
            }

            $price = Price::for((int) $variant->offer->price, $listing, $settings);
            $stock = $variant->sellableStock();

            $body = array_filter([
                'is_active' => true,
                'order_limit' => $settings->order_limit,
                'marketplace_seller_stock' => $stock,
                'supplier_code' => $variant->sku,
                'price' => $price,
                'warranty_id' => $warranty ? (int) $warranty : null,
                'site' => 'digikala',
                'shipping_type' => $shipping,
                'lead_time' => $settings->lead_time,
                'fbs_lead_time' => $settings->lead_time,
                'size_id' => $sizeId,
            ], fn ($v) => $v !== null);

            // The shop ships its own parcels («خودمون میخوایم ارسال کنه»),
            // but Digikala's support said a new seller may not be offered
            // that at first. A refusal about shipping is asked once more
            // with Digikala shipping, and the rest of this shoe follows
            // whichever was accepted, so it never stops a size going up.
            try {
                $answer = $this->client->post("/open-api/v1/variants/creation/{$listing->dk_product_id}", $body);
            } catch (Refused $refused) {
                if ($shipping !== 'seller' || ! self::aboutShipping($refused->getMessage())) {
                    throw $refused;
                }
                $shipping = 'digikala';
                $answer = $this->client->post("/open-api/v1/variants/creation/{$listing->dk_product_id}", ['shipping_type' => $shipping] + $body);
            }

            $listing->sizes()->create([
                'variant_id' => $variant->id,
                'dk_variant_id' => Client::pick($answer, 'data.id', 'data.data.id'),
                'sent_price' => $price,
                'sent_stock' => $stock,
                'synced_at' => now(),
            ]);
        }

        $listing->forceFill([
            'status' => 'live',
            'note' => trim(($shipping === 'digikala' ? 'دیجی‌کالا «ارسال توسط فروشنده» را نپذیرفت؛ سایزها با «ارسال توسط دیجی‌کالا» ساخته شدند. ' : '')
                .($missing === [] ? '' : 'این سایزها در دیجی‌کالا پیدا نشدند و فرستاده نشدند: '.implode('، ', $missing))) ?: null,
        ])->save();

        return true;
    }

    /**
     * Price and stock for every live size, only where either moved.
     */
    public function sync(DigikalaSetting $settings): int
    {
        $prices = [];
        $stocks = [];
        $changed = [];

        $rows = DigikalaListingSize::query()
            ->whereNotNull('dk_variant_id')
            ->whereHas('listing', fn ($q) => $q->where('status', 'live'))
            ->with(['listing', 'variant.offer', 'variant.stock'])
            ->get();

        foreach ($rows as $row) {
            $variant = $row->variant;
            $listed = $variant && $variant->isListed();
            $stock = $listed ? $variant->sellableStock() : 0;
            $price = $listed ? Price::for((int) $variant->offer->price, $row->listing, $settings) : (int) $row->sent_price;

            if ($price !== (int) $row->sent_price) {
                $prices[] = ['variant_id' => (int) $row->dk_variant_id, 'payload' => ['selling_price' => $price]];
            }
            if ($stock !== (int) $row->sent_stock) {
                $stocks[] = ['variant_id' => (int) $row->dk_variant_id, 'payload' => ['seller_stock' => $stock]];
            }
            if ($price !== (int) $row->sent_price || $stock !== (int) $row->sent_stock) {
                $changed[] = [$row, $price, $stock];
            }
        }

        foreach (array_chunk($prices, 50) as $chunk) {
            $this->client->post('/open-api/v1/batch/variant/update', ['items' => $chunk]);
        }
        foreach (array_chunk($stocks, 50) as $chunk) {
            $this->client->post('/open-api/v1/batch/variant/seller-stock/update', ['items' => $chunk]);
        }

        foreach ($changed as [$row, $price, $stock]) {
            $row->forceFill(['sent_price' => $price, 'sent_stock' => $stock, 'synced_at' => now()])->save();
        }

        return count($changed);
    }

    /**
     * Digikala's size values for a theme, keyed the way `sizeKey()` folds ours:
     * «۳۸», «38» and «38 EU» are one size.
     *
     * @return array<string, int>
     */
    private function sizes(int $themeId, DigikalaListing $listing): array
    {
        $found = [];
        $product = $listing->product;
        $categoryId = SendProduct::sectionFor($product)?->dk_category_id;

        for ($page = 1; $page <= 5; $page++) {
            $answer = $this->client->get("/open-api/v1/variants/creation/themes/{$themeId}/theme-values", array_filter([
                'product_id' => $listing->dk_product_id,
                'category_id' => $categoryId,
                'page' => $page,
            ]));

            foreach ((array) data_get($answer, 'data.items', []) as $item) {
                foreach ([data_get($item, 'titleFa'), data_get($item, 'titleEn'), data_get($item, 'value.value')] as $label) {
                    if ($label !== null && $label !== '') {
                        $found[self::sizeKey((string) $label)] ??= (int) data_get($item, 'id');
                    }
                }
            }

            if ($page >= (int) data_get($answer, 'data.pager.total_pages', 1)) {
                break;
            }
        }

        return $found;
    }

    public static function sizeKey(string $size): string
    {
        return preg_replace('/[^0-9.]/', '', latin_digits($size)) ?: mb_strtolower(trim($size));
    }

    /** Whether a refusal is about how the parcel is sent. */
    public static function aboutShipping(string $message): bool
    {
        return (bool) preg_match('/shipping|fbs|ارسال|انبار/iu', $message);
    }
}
