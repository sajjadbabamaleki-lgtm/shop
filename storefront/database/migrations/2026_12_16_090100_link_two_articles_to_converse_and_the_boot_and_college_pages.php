<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Daily SEO run of 2026-12-16: two older articles get links to pages that
 * did not exist, or were not live, when they were written.
 *
 * - The light-sneakers piece is about pale everyday sneakers; the All Star
 *   article went up this morning and the shop sells white and cream All
 *   Stars, so it gains that article and the Converse page.
 * - The foot-measuring guide applies to every shoe the shop sells and linked
 *   only to the sneakers; it gains the boot and college sections.
 *
 * Added to each article's links, never replacing one. Nothing in either
 * article's text, slug or date changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->add('ست-کردن-کتونی-روشن-با-لباس-روزمره', [
            ['label' => 'کانورس ال استار ساق بلند یا ساق کوتاه', 'path' => '/articles/کانورس-ال-استار-ساق-بلند-یا-ساق-کوتاه'],
            ['label' => 'کانورس', 'path' => '/brands/converse'],
        ]);

        $this->add('اندازه-گرفتن-درست-سایز-پا-در-خانه', [
            ['label' => 'بوت و نیم‌بوت', 'path' => '/categories/boot'],
            ['label' => 'کفش کالج', 'path' => '/categories/college'],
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

    public function down(): void
    {
        // Links only; the earlier state is not worth restoring.
    }
};
