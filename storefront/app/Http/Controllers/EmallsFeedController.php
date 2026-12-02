<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Product;
use App\Models\Variant;
use App\Support\Seo\PageFacts;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * ایمالز's product feed — the same request and answer as their official
 * WordPress plugin, «Emalls Extraction API - Official» 1.4.0.
 *
 * Emalls publish no document for a shop that is not WordPress (searched
 * 2026-12-02); what they do publish is that plugin, on wordpress.org, and it is
 * the whole contract: a POST to `/wp-json/emalls_ext/v1/products` carrying
 * `token`, `page`, `limit` (≤100) and `variation`, the token checked by posting
 * it with this shop's domain to `https://emalls.ir/swservice/wp_plugin.ashx`
 * (valid when `success` and «the token is valid»), and an answer of `count`,
 * `max_pages` and `products`, each with the fields `row()` writes. Serving the
 * same path means Emalls can read this shop exactly as they read a WordPress
 * one; the shop still has to register with them and give them the address.
 *
 * Two things copied from the plugin on purpose: a valid token is remembered
 * for an hour rather than asked about on every page, and **when emalls.ir
 * cannot be reached the request is served anyway** — the plugin's own rule,
 * and the data is the public catalogue, every word of which is on the shop's
 * pages. A token Emalls answers is not valid is refused with 401.
 *
 * **Prices are Toman**, as ترب's are: a WooCommerce shop in Iran prices in
 * Toman, and that is what this feed's readers expect. This application stores
 * Rial; `intdiv` by ten, as `TorobFeedController::toman()` explains.
 *
 * Central's catalogue, bound by hand, like ترب's feed: this is a machine's POST,
 * not a visitor at an address, so `ResolveTenant` never ran.
 */
class EmallsFeedController extends Controller
{
    public const VERSION = '1.4.0';

    private const CHECK_URL = 'https://emalls.ir/swservice/wp_plugin.ashx';

    public function __invoke(Request $request): JsonResponse
    {
        $token = trim((string) $request->input('token', ''));
        $domain = preg_replace('/^www\./i', '', (string) parse_url(url('/'), PHP_URL_HOST));

        if (! $this->tokenIsGood($token, $domain)) {
            return response()->json([
                'Error' => 'Invalid token',
                'TokenSend' => $token,
                'plugin_version' => self::VERSION,
                'shop_domain' => $domain,
            ], 401, [], JSON_UNESCAPED_UNICODE);
        }

        app(TenantContext::class)->set(Branch::central());

        $limit = min(max((int) $request->input('limit', 100), 1), 100);
        $page = max((int) $request->input('page', 1), 1);

        $catalogue = Product::query()
            ->listable()
            ->with(['media', 'brand', 'categories', 'variants.offer', 'variants.stock'])
            ->orderByDesc('id');

        $paged = $catalogue->paginate($limit, ['*'], 'page', $page);

        return response()->json([
            'count' => $paged->total(),
            'max_pages' => $paged->lastPage(),
            'products' => $paged->getCollection()->map(fn (Product $p) => $this->row($p))->values(),
            'Version' => self::VERSION,
            'NeedSession' => false,
            'TokenSendByEmalls' => $token,
            'metadata' => [
                'plugin_version' => self::VERSION,
                'php_version' => PHP_VERSION,
                'shop_domain' => $domain,
            ],
        ], 200, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function tokenIsGood(string $token, string $domain): bool
    {
        if ($token === '') {
            return false;
        }

        $key = 'emalls:token:'.sha1($token.'|'.$domain);

        if (Cache::get($key) === true) {
            return true;
        }

        try {
            $answer = Http::asForm()->timeout(5)->post(self::CHECK_URL, [
                'token' => $token,
                'shop_domain' => $domain,
                'version' => self::VERSION,
            ])->json();
        } catch (Throwable) {
            // The plugin's rule: Emalls unreachable is not a refusal.
            return true;
        }

        $good = is_array($answer) && ($answer['success'] ?? false) && ($answer['message'] ?? null) === 'the token is valid';

        if ($good) {
            Cache::put($key, true, 3600);
        }

        return $good;
    }

    /** One product, in the plugin's field names. */
    private function row(Product $product): array
    {
        $offers = $product->variants->map(fn (Variant $v) => $v->offer)->filter(fn ($o) => $o && $o->status === 'active');
        $cheapest = $offers->sortBy('price')->first();
        $price = $cheapest ? intdiv((int) $cheapest->price, 10) : 0;
        $was = $cheapest && $cheapest->hasActivePromotion() && $cheapest->compare_at_price
            ? intdiv((int) $cheapest->compare_at_price, 10)
            : $price;

        $primary = $product->primaryMedia();
        $images = $product->media
            ->sortByDesc(fn ($m) => $m->is($primary))
            ->map(fn ($m) => url($m->path))
            ->unique()->values()->all();

        $sizes = $product->variants
            ->filter(fn (Variant $v) => $v->status === 'active')
            ->pluck('size_value')->filter()->unique()->sort()->values();

        $spec = array_filter([
            'برند' => $product->brand?->name,
            'رنگ' => PageFacts::colourOf($product),
            'سایز' => $sizes->isNotEmpty() ? $sizes->implode('، ') : null,
            'جنس' => $product->material,
            'شناسه کالا' => $product->defaultVariant?->sku,
        ], fn ($v) => $v !== null && $v !== '');

        return [
            'title' => PageFacts::nameWithColour($product),
            'subtitle' => $product->title_latin ?: '',
            'parent_id' => 0,
            'page_unique' => $product->id,
            'current_price' => $price,
            'old_price' => $was,
            'availability' => $product->variants->contains(fn (Variant $v) => $v->isSellable()) ? 'instock' : 'outofstock',
            'image_links' => $images,
            'image_link' => $images[0] ?? null,
            'category_name' => $product->categories->first()?->name ?? '',
            'page_url' => storefront_route('product', $product),
            'short_desc' => $product->description ? Str::limit(trim(strip_tags($product->description)), 500, '') : '',
            'spec' => $spec === [] ? [] : [$spec],
            'date_added' => $product->created_at?->toAtomString(),
            'date_updated' => $product->updated_at?->toAtomString(),
            'product_type' => 'simple',
            'registry' => '',
            'guarantee' => '',
        ];
    }
}
