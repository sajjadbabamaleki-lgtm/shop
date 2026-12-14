<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Product;
use App\Models\Variant;
use App\Support\Seo\PageFacts;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

/**
 * اسنپ‌پی's product feed, for their «جستجوی سرویس اعتباری» — the hand-built
 * feed of their academy page «نمایش محصولات در جستجوی اسنپ‌پی» (v1.0, read off
 * the client's own screenshots on 2026-12-14; the page refuses this container).
 *
 * Their plugin is WooCommerce-only, so a shop like this one gives them «a
 * fixed link» to a JSON file «updated daily», with these fields: `id`,
 * `title` (full: brand, model, the main words), `subtitle` (the Latin name),
 * `link`, `image_link` (an array, the main photograph first), `availability`
 * (`in stock` / `out of stock`), `regular_price` and `sale_price` **in Toman**,
 * `category` (as precise as possible), `brand`, `description` (an object of
 * attribute ⇒ value), `GTIN`, and the optional `color`, `size`,
 * `cost_shipping`, `delivery_time`. That list is the whole contract; no shape
 * around it is specified, so the answer is a plain JSON array of rows.
 *
 * GET and public, unlike ترب's POST: a fixed link is what they asked for, and
 * every figure in it is on the shop's own pages. Built once an hour per host
 * (every link is absolute) — «daily» is the floor, and an hour is what keeps a
 * crawler asking for it repeatedly from costing the live machine anything.
 *
 * Their warning applies to `id` and `link`: «از تغییر لینک محصولات خودداری
 * کنید» — the id is the product row's own, never renumbered.
 *
 * Central's catalogue, bound by hand: a machine's request, not a visitor at a
 * branch's address. Prices are stored in Rial here; `intdiv` by ten, as
 * `TorobFeedController::toman()` explains.
 */
class SnappPayFeedController extends Controller
{
    public const TTL = 3600;

    public function __invoke(): Response
    {
        $key = 'snapppay:feed:'.sha1(url('/'));

        $json = Cache::remember($key, self::TTL, function () {
            app(TenantContext::class)->set(Branch::central());

            $rows = Product::query()
                ->listable()
                ->with(['media', 'brand', 'categories', 'variants.offer', 'variants.stock'])
                ->orderByDesc('id')
                ->get()
                ->map(fn (Product $p) => $this->row($p))
                ->filter()
                ->values();

            return json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        });

        return response($json, 200, [
            'Content-Type' => 'application/json; charset=utf-8',
            'Cache-Control' => 'public, max-age='.self::TTL,
        ]);
    }

    /** One product in their field names, or null when it has no price here. */
    private function row(Product $product): ?array
    {
        $offers = $product->variants
            ->filter(fn (Variant $v) => $v->isListed())
            ->map(fn (Variant $v) => $v->offer)
            ->filter();

        $cheapest = $offers->sortBy('price')->first();

        if (! $cheapest) {
            return null;
        }

        $price = intdiv((int) $cheapest->price, 10);
        $was = $cheapest->hasActivePromotion() && $cheapest->compare_at_price
            ? intdiv((int) $cheapest->compare_at_price, 10)
            : $price;

        $primary = $product->primaryMedia();
        $images = $product->media
            ->sortByDesc(fn ($m) => $m->is($primary))
            ->map(fn ($m) => url($m->path))
            ->unique()->values()->all();

        $sizes = $product->variants
            ->filter(fn (Variant $v) => $v->isSellable())
            ->pluck('size_value')->filter()->unique()->sort()->values();

        $colour = PageFacts::colourOf($product);
        $category = $product->categories->sortByDesc('parent_id')->first()?->name;

        $description = array_filter([
            'برند' => $product->brand?->name,
            'مدل' => $product->title_latin ?: null,
            'رنگ' => $colour,
            'سایزهای موجود' => $sizes->isNotEmpty() ? $sizes->implode('، ') : null,
            'جنس' => $product->material,
            'دسته' => $category,
            'شناسه کالا' => $product->defaultVariant?->sku,
        ], fn ($v) => $v !== null && $v !== '');

        return [
            'id' => (string) $product->id,
            'title' => PageFacts::nameWithColour($product),
            'subtitle' => $product->title_latin ?: '',
            'link' => storefront_route('product', $product),
            'image_link' => $images,
            'availability' => $sizes->isNotEmpty() ? 'in stock' : 'out of stock',
            'regular_price' => $was,
            'sale_price' => $price,
            'category' => $category ?? '',
            'brand' => $product->brand?->name ?? '',
            'description' => (object) $description,
            'GTIN' => '',
            'color' => $colour ?? '',
            'size' => $sizes->map(fn ($s) => (string) $s)->all(),
        ];
    }
}
