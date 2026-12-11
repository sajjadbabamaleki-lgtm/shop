<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Daily SEO run, 2026-12-11: two more older articles gain links to pages that
 * now exist. Links are **added**, never in place of one already there, and
 * text, slugs and dates are not touched.
 *
 * - «ست کردن کتونی روشن با لباس روزمره» is about white and light trainers and
 *   linked only to brands; `/collections/white-sneakers` is exactly its
 *   subject.
 * - «اندازه گرفتن درست سایز پا در خانه» predates `shop_links`; the shop's own
 *   size chart is the next thing its reader needs.
 */
return new class extends Migration
{
    private const LINKS = [
        'ست-کردن-کتونی-روشن-با-لباس-روزمره' => [
            ['label' => 'کتونی سفید زنانه', 'path' => '/collections/white-sneakers'],
        ],
        'اندازه-گرفتن-درست-سایز-پا-در-خانه' => [
            ['label' => 'راهنمای سایز', 'path' => '/size-guide'],
            ['label' => 'ونس و کتونی', 'path' => '/categories/sneaker'],
        ],
    ];

    public function up(): void
    {
        foreach (self::LINKS as $slug => $add) {
            $article = DB::table('articles')->where('slug', $slug)->first();

            if (! $article) {
                continue;
            }

            $links = json_decode((string) $article->shop_links, true) ?: [];
            $have = array_column($links, 'path');

            foreach ($add as $link) {
                if (! in_array($link['path'], $have, true)) {
                    $links[] = $link;
                }
            }

            DB::table('articles')->where('id', $article->id)
                ->update(['shop_links' => json_encode($links, JSON_UNESCAPED_UNICODE)]);
        }
    }

    public function down(): void
    {
        // Links are additive and harmless; nothing to undo.
    }
};
