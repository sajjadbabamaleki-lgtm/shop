<?php

namespace App\Support\SnappPay;

use App\Models\Branch;
use App\Models\Product;
use App\Models\Variant;
use App\Support\Seo\PageFacts;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Collection;

/**
 * The rows of اسنپ‌پی's product feed, in their field names — built here so the
 * feed and the panel's watch on it (`FeedWatch`) read one list. See
 * `SnappPayFeedController` for the contract.
 */
class Feed
{
    /** @return Collection<int, array<string, mixed>> */
    public function rows(): Collection
    {
        $context = app(TenantContext::class);
        $was = $context->branchOrNull();
        $context->set(Branch::central());

        try {
            return Product::query()
                ->listable()
                ->with(['media', 'brand', 'categories', 'variants.offer', 'variants.stock'])
                ->orderByDesc('id')
                ->get()
                ->map(fn (Product $p) => $this->row($p))
                ->filter()
                ->values();
        } finally {
            $was ? $context->set($was) : $context->forget();
        }
    }

    /** One product in their field names, or null when it has no price here. */
    public function row(Product $product): ?array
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
