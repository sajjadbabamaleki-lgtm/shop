<?php

namespace App\Support\Digikala;

use App\Models\Product;
use Illuminate\Support\Collection;

/**
 * The other colours of one shoe, for answering Digikala once for all of them
 * — «جردن ساق بلند کرم گرید A» and «… صورتی گرید A», six «کتونی آن رانینگ».
 *
 * Looser than `ModelGroup` on purpose, because a person ticks the result: the
 * same brand, a section in common, and the same words once colours are taken
 * out — the shoe's own `display_color`s, a «رنگ …» tail, and the colour words
 * this shop writes into titles without «رنگ». «ساق بلند» and «ساق کوتاه»,
 * «گرید A» and «گرید A+» are not colours, so they still tell shoes apart.
 */
final class Siblings
{
    private const COLOURS = [
        'کرم', 'کرمی', 'سفید', 'مشکی', 'سیاه', 'صورتی', 'قرمز', 'آبی', 'سبز', 'زرد', 'طوسی', 'خاکستری',
        'نقره', 'نقره ای', 'طلایی', 'قهوه', 'قهوه ای', 'بنفش', 'نارنجی', 'کالباسی', 'سرمه', 'سرمه ای',
        'یشمی', 'بژ', 'شیری', 'خاکی', 'زرشکی', 'گلبهی', 'لیمویی', 'نسکافه ای', 'عسلی', 'ای',
    ];

    /** @return Collection<int, Product> */
    public static function of(Product $product): Collection
    {
        $product->loadMissing(['categories', 'variants']);
        $key = self::key($product);
        $sections = $product->categories->pluck('id');

        if ($key === '' || $sections->isEmpty()) {
            return collect();
        }

        return Product::query()
            ->whereKeyNot($product->id)
            ->where('status', 'active')
            ->when($product->brand_id, fn ($q) => $q->where('brand_id', $product->brand_id), fn ($q) => $q->whereNull('brand_id'))
            ->whereHas('categories', fn ($q) => $q->whereIn('categories.id', $sections))
            ->with('variants')
            ->orderBy('title')
            ->get()
            ->filter(fn (Product $other) => self::key($other) === $key)
            ->values();
    }

    public static function key(Product $product): string
    {
        $title = (string) preg_split('/\s+رنگ(\s+|$)/u', (string) $product->title, 2)[0];
        $words = self::words($title);
        $colours = collect($product->variants ?? [])->pluck('display_color')->filter()
            ->flatMap(fn (string $c) => self::words($c))
            ->merge(collect(self::COLOURS)->flatMap(fn (string $c) => self::words($c)))
            ->unique()->all();

        return implode(' ', array_values(array_diff($words, $colours)));
    }

    /** @return list<string> */
    private static function words(string $text): array
    {
        $text = mb_strtolower(fold_persian(str_replace("\u{200C}", ' ', $text)));

        return array_values(array_filter(preg_split('/[\s\-_،,()]+/u', $text) ?: [], fn ($w) => $w !== ''));
    }
}
