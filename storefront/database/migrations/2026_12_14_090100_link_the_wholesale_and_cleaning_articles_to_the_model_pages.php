<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Daily SEO run of 2026-12-14: two articles get links to pages that answer
 * what they talk about.
 *
 * - The wholesale guide names Converse All Star, Samba and New Balance as the
 *   models that sell all year and linked only to sections; it gains the three
 *   pages for those makes. Added to its links, never replacing one.
 * - The sneaker-cleaning guide (still queued) sent readers to two searches,
 *   «?q=کانورس» and «?q=سامبا». A search result has no title, no guide and no
 *   canonical of its own; the brand and the model page have all three. Each
 *   search is swapped only while it is still exactly the one that migration
 *   wrote, so a link the shop changed by hand is left alone.
 *
 * Nothing in either article's text, slug or date changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->add('راهنمای-خرید-عمده-کفش-زنانه-برای-بوتیک', [
            ['label' => 'کانورس ال استار', 'path' => '/brands/converse'],
            ['label' => 'آدیداس سامبا', 'path' => '/collections/adidas-samba'],
            ['label' => 'نیوبالانس', 'path' => '/brands/new-balance'],
        ]);

        $this->swap('تمیز-کردن-و-نگهداری-کتونی-و-ونس', [
            '/search?q=کانورس' => ['label' => 'کانورس ال استار', 'path' => '/brands/converse'],
            '/search?q=سامبا' => ['label' => 'آدیداس سامبا', 'path' => '/collections/adidas-samba'],
        ]);
        $this->add('تمیز-کردن-و-نگهداری-کتونی-و-ونس', [
            ['label' => 'کتونی سفید زنانه', 'path' => '/collections/white-sneakers'],
        ]);
    }

    /** @param list<array{label: string, path: string}> $links */
    private function add(string $slug, array $links): void
    {
        $article = DB::table('articles')->where('slug', $slug)->first();

        if (! $article) {
            return;
        }

        $have = json_decode($article->shop_links ?? '[]', true) ?: [];
        $paths = array_column($have, 'path');

        foreach ($links as $link) {
            if (! in_array($link['path'], $paths, true)) {
                $have[] = $link;
                $paths[] = $link['path'];
            }
        }

        DB::table('articles')->where('id', $article->id)
            ->update(['shop_links' => json_encode($have, JSON_UNESCAPED_UNICODE)]);
    }

    /** @param array<string, array{label: string, path: string}> $swaps */
    private function swap(string $slug, array $swaps): void
    {
        $article = DB::table('articles')->where('slug', $slug)->first();

        if (! $article) {
            return;
        }

        $have = json_decode($article->shop_links ?? '[]', true) ?: [];
        $paths = array_column($have, 'path');

        foreach ($have as $i => $link) {
            $to = $swaps[$link['path'] ?? ''] ?? null;

            if ($to && ! in_array($to['path'], $paths, true)) {
                $have[$i] = $to;
                $paths[] = $to['path'];
            }
        }

        DB::table('articles')->where('id', $article->id)
            ->update(['shop_links' => json_encode(array_values($have), JSON_UNESCAPED_UNICODE)]);
    }

    public function down(): void
    {
        // Links only; the earlier state is not worth restoring.
    }
};
