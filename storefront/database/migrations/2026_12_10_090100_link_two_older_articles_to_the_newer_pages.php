<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Daily SEO run, 2026-12-10: two older articles point at pages that did not
 * exist when they were written.
 *
 * - «جردن وان ساق کوتاه یا ساق بلند» (2026-12-02) linked only to the Jordan
 *   brand and the whole sneaker section; the two model pages it is literally
 *   about, `/collections/jordan-1-low` and `/collections/jordan-1-high`, came
 *   on 2026-12-09. They are **added**, never in place of a link already there.
 * - «نگهداری از کفش چرم در زمستان» (2026-09-01) predates `shop_links` and has
 *   none; it is about boots in the salt and the wet, so it gets the boot
 *   section and its two collections. **Only when it still has none** — a list
 *   typed in the panel is the shop's and is left alone.
 *
 * Text, slugs and dates are not touched.
 */
return new class extends Migration
{
    private const JORDAN = 'جردن-وان-ساق-کوتاه-یا-ساق-بلند';

    private const WINTER = 'نگهداری-از-کفش-چرم-در-زمستان';

    public function up(): void
    {
        $jordan = DB::table('articles')->where('slug', self::JORDAN)->first();

        if ($jordan) {
            $links = json_decode((string) $jordan->shop_links, true) ?: [];
            $have = array_column($links, 'path');

            foreach ([
                ['label' => 'جردن وان ساق کوتاه', 'path' => '/collections/jordan-1-low'],
                ['label' => 'جردن وان ساق بلند', 'path' => '/collections/jordan-1-high'],
            ] as $link) {
                if (! in_array($link['path'], $have, true)) {
                    $links[] = $link;
                }
            }

            DB::table('articles')->where('id', $jordan->id)
                ->update(['shop_links' => json_encode($links, JSON_UNESCAPED_UNICODE)]);
        }

        $winter = DB::table('articles')->where('slug', self::WINTER)->first();

        if ($winter && (json_decode((string) $winter->shop_links, true) ?: []) === []) {
            DB::table('articles')->where('id', $winter->id)->update(['shop_links' => json_encode([
                ['label' => 'بوت و نیم‌بوت', 'path' => '/categories/boot'],
                ['label' => 'نیم بوت زنانه', 'path' => '/collections/ankle-boots'],
                ['label' => 'چکمه زنانه', 'path' => '/collections/long-boots'],
            ], JSON_UNESCAPED_UNICODE)]);
        }
    }

    public function down(): void
    {
        // Links are additive and harmless; nothing to undo.
    }
};
