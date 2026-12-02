<?php

namespace App\Support\Catalogue;

use App\Models\Product;

/**
 * Which products are one shoe in different colours — for ترب's
 * `product_group_id`, so «چند عنوان تکراری» becomes one entry with colours.
 *
 * The rule is the strict one, written with the live catalogue in front of it
 * (2026-12-01, all 186 products read off the sitemap): **the same brand, and
 * the same title once its colour tail is taken off** — everything from «رنگ»
 * on, which is how this shop writes a colourway («کتونی گلدن گوس رنگ صورتی»),
 * or nothing when the colour lives only in the slug («کتونی نایک وی تو کی» ×8).
 * Folded, so «نقره‌ای» and «نقره ای» do not split a family.
 *
 * Strict in the direction that is safe. Two spellings of one model («نیم‌ساق»
 * and «نیمساق»), or a colour written without «رنگ» («تراویس اسکات آبی طوسی»),
 * stay apart — which is today's state, a duplicate entry. Two different shoes
 * can only merge if the shop gave them the same name and brand, and then the
 * shop already calls them one model. «ساق کوتاه» and «ساق بلند» are words of
 * the title, so the two Jordan Ones stay two groups.
 *
 * A group id is sent only for a family of two or more listed products; a lone
 * product has nothing to be grouped with.
 */
final class ModelGroup
{
    /** @var array<string, int>|null family key ⇒ how many listed products share it */
    private ?array $sizes = null;

    public static function key(Product $product): string
    {
        $title = trim((string) preg_split('/\s+رنگ(\s+|$)/u', (string) $product->title, 2)[0]);
        $title = preg_replace('/\s+/u', ' ', fold_persian($title));

        return ($product->brand_id ?? 0).'|'.$title;
    }

    /** The id ترب receives, or null for a product with no siblings. */
    public function id(Product $product): ?string
    {
        $this->sizes ??= Product::query()->listable()->get(['id', 'title', 'brand_id'])
            ->countBy(fn (Product $p) => self::key($p))
            ->all();

        $key = self::key($product);

        return ($this->sizes[$key] ?? 0) >= 2 ? 'model-'.substr(sha1($key), 0, 16) : null;
    }
}
