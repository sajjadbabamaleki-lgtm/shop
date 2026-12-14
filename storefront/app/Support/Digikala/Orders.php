<?php

namespace App\Support\Digikala;

use App\Models\Branch;
use App\Models\BranchInventory;
use App\Models\DigikalaListingSize;
use App\Models\DigikalaOrder;
use App\Models\DigikalaOrderItem;
use App\Models\InventoryMovement;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * Digikala's orders for this shop, in the panel, and the shelf they share.
 *
 * This shop ships its own Digikala parcels («ارسال توسط فروشنده»), so its
 * orders are Digikala's *ship-by-seller* list: who bought what, where it goes,
 * and the next step Digikala expects (`processing` → `processed` →
 * `full_delivered_to_customer`). Every step, the tracking code and a cancel
 * are sent from here, then the order is read back from Digikala rather than
 * assumed — their answer is the state.
 *
 * **One shelf.** A shoe sold on Digikala comes off central's shelf the first
 * time the order is seen, as a `sale` movement referencing the line, and a
 * line Digikala cancels puts back exactly what it took, as a `return`. That
 * makes this the one more place that writes `branch_inventory`, for the same
 * reason the inventory screen is one: the goods left the building. It never
 * takes the shelf below what the site's own orders hold reserved — the CHECK
 * would refuse it, and those pairs are promised — and a line it could not
 * fully cover is said in the order's note: that is an oversell somebody has to
 * phone about, and nothing else would notice it.
 */
class Orders
{
    public const REFERENCE = 'digikala_order_item';

    public function __construct(
        private readonly Client $client,
        private readonly TenantContext $tenant,
    ) {}

    /** @return int how many orders were new */
    public function pull(): int
    {
        $new = 0;

        for ($page = 1; $page <= 10; $page++) {
            $answer = $this->client->get('/open-api/v1/ship-by-seller-orders', ['page' => $page, 'size' => 50]);

            foreach ((array) data_get($answer, 'data.items', []) as $shipment) {
                $new += $this->keep((array) $shipment) ? 1 : 0;
            }

            if ($page >= (int) data_get($answer, 'data.pager.total_pages', 1)) {
                break;
            }
        }

        return $new;
    }

    /** One shipment from their list, written here. True when it was new. */
    public function keep(array $shipment): bool
    {
        $shipmentId = (int) data_get($shipment, 'shipmentId');
        if ($shipmentId <= 0) {
            return false;
        }

        $order = DigikalaOrder::query()->firstOrNew(['shipment_id' => $shipmentId]);
        $wasNew = ! $order->exists;

        $order->fill([
            'dk_order_id' => data_get($shipment, 'orderId'),
            'status' => data_get($shipment, 'status.text'),
            'status_label' => data_get($shipment, 'status.text_fa'),
            'next_status' => data_get($shipment, 'nextStatus'),
            'is_cancelled' => (bool) data_get($shipment, 'isCancelled', false),
            'order_date' => data_get($shipment, 'orderDate'),
            'promise_date' => data_get($shipment, 'postPromiseDate') ?: data_get($shipment, 'promiseDate'),
            'customer_name' => data_get($shipment, 'customer_name'),
            'customer_phone' => data_get($shipment, 'customer_phone_number'),
            'customer_address' => data_get($shipment, 'customer_address'),
            'customer_postal_code' => data_get($shipment, 'customer_postal_code'),
            'tracking_code' => data_get($shipment, 'trackingCode') ?: $order->tracking_code,
            'shipping_cost' => (int) data_get($shipment, 'shippingCost', 0),
            'cancel_reasons' => array_values((array) data_get($shipment, 'itemRejectionOptions', [])),
        ])->save();

        foreach ((array) data_get($shipment, 'variants', []) as $line) {
            $this->line($order, (array) $line);
        }

        return $wasNew;
    }

    private function line(DigikalaOrder $order, array $line): void
    {
        $itemId = (int) data_get($line, 'orderItemId');
        if ($itemId <= 0) {
            return;
        }

        $dkVariant = (int) data_get($line, 'variantId');
        $item = DigikalaOrderItem::query()->firstOrNew(['order_item_id' => $itemId]);
        $item->fill([
            'digikala_order_id' => $order->id,
            'dk_variant_id' => $dkVariant ?: null,
            'variant_id' => $item->variant_id ?? DigikalaListingSize::query()->where('dk_variant_id', $dkVariant)->value('variant_id'),
            'title' => (string) (data_get($line, 'title') ?: 'کالای دیجی‌کالا'),
            'size' => data_get($line, 'size'),
            'image_url' => data_get($line, 'image_url'),
            'count' => max(1, (int) data_get($line, 'count', 1)),
            'price' => (int) data_get($line, 'price', 0),
            'is_cancelled' => $order->is_cancelled || (bool) data_get($line, 'cancellation_status', false),
        ])->save();

        if ($item->variant_id === null) {
            return;
        }

        if ($item->is_cancelled && $item->stock_taken > 0) {
            $this->putBack($order, $item);
        } elseif (! $item->is_cancelled && ! $item->stock_settled) {
            $this->take($order, $item);
        }
    }

    private function take(DigikalaOrder $order, DigikalaOrderItem $item): void
    {
        $this->tenant->forBranch(Branch::central(), function () use ($order, $item) {
            DB::transaction(function () use ($order, $item) {
                $shelf = BranchInventory::query()->where('variant_id', $item->variant_id)->lockForUpdate()->first();
                $free = $shelf ? max(0, $shelf->stock_on_hand - $shelf->stock_reserved) : 0;
                $taken = min($free, $item->count);

                if ($taken > 0) {
                    $shelf->stock_on_hand -= $taken;
                    $shelf->save();

                    InventoryMovement::create([
                        'branch_id' => $this->tenant->id(),
                        'variant_id' => $item->variant_id,
                        'type' => 'sale',
                        'quantity' => -$taken,
                        'reference_type' => self::REFERENCE,
                        'reference_id' => $item->id,
                        'note' => 'Sold on Digikala, shipment '.$order->shipment_id.'.',
                    ]);

                    // Digikala already lowered its own count for this sale, so
                    // the follow-up must not send the same change back.
                    DigikalaListingSize::query()->where('variant_id', $item->variant_id)
                        ->update(['sent_stock' => DB::raw('GREATEST(sent_stock - '.(int) $taken.', 0)')]);
                }

                $item->forceFill(['stock_taken' => $taken, 'stock_settled' => true])->save();

                if ($taken < $item->count) {
                    $short = $item->count - $taken;
                    $order->forceFill(['note' => trim($order->note."\nموجودی «{$item->title}» در فروشگاه برای {$short} عدد کافی نبود؛ این سفارش را بررسی کنید.")])->save();
                }
            });
        });
    }

    private function putBack(DigikalaOrder $order, DigikalaOrderItem $item): void
    {
        $this->tenant->forBranch(Branch::central(), function () use ($order, $item) {
            DB::transaction(function () use ($order, $item) {
                $shelf = BranchInventory::query()->where('variant_id', $item->variant_id)->lockForUpdate()->first();
                if ($shelf) {
                    $shelf->stock_on_hand += $item->stock_taken;
                    $shelf->save();

                    InventoryMovement::create([
                        'branch_id' => $this->tenant->id(),
                        'variant_id' => $item->variant_id,
                        'type' => 'return',
                        'quantity' => $item->stock_taken,
                        'reference_type' => self::REFERENCE,
                        'reference_id' => $item->id,
                        'note' => 'Cancelled on Digikala, shipment '.$order->shipment_id.'.',
                    ]);
                }

                $item->forceFill(['stock_taken' => 0])->save();
            });
        });
    }

    /** Re-read one shipment from Digikala after acting on it. */
    public function refresh(DigikalaOrder $order): void
    {
        $answer = $this->client->get('/open-api/v1/ship-by-seller-orders/'.$order->shipment_id);
        $shipment = data_get($answer, 'data.shipment') ?? data_get($answer, 'data');
        if (is_array($shipment) && data_get($shipment, 'shipmentId')) {
            $this->keep($shipment);
        }
    }

    public function advance(DigikalaOrder $order, string $status, ?string $code = null): void
    {
        $this->client->put('/open-api/v1/ship-by-seller-orders/update-status', array_filter([
            'order_shipment_id' => $order->shipment_id,
            'new_status' => $status,
            'verification_code' => $code !== null && $code !== '' ? (int) latin_digits($code) : null,
        ], fn ($v) => $v !== null));
    }

    public function track(DigikalaOrder $order, string $code): void
    {
        $this->client->post('/open-api/v1/ship-by-seller-orders/tracking-code', [
            'order_shipment_id' => $order->shipment_id,
            'tracking_codes' => [['tracking_code' => $code]],
            'infra_type' => 'post',
        ]);

        $order->forceFill(['tracking_code' => $code])->save();
    }

    public function cancel(DigikalaOrder $order, DigikalaOrderItem $item, int $reason): void
    {
        $this->client->post('/open-api/v1/ship-by-seller-orders/cancel-item', [
            'order_shipment_id' => $order->shipment_id,
            'item_id' => $item->order_item_id,
            'reason_id' => $reason,
            'count' => $item->count,
        ]);
    }
}
