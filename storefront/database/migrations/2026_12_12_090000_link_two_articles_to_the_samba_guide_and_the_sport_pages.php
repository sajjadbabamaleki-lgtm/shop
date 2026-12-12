<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Daily SEO run, 2026-12-12: two older articles gain links to pages that came
 * after them. Links are **added**, never in place of one already there, and
 * text, slugs and dates are not touched.
 *
 * - «ست کردن کتونی روشن با لباس روزمره» is about pairing light trainers with
 *   everyday clothes; the Samba styling guide, live from today, answers the
 *   same question for the one model a dozen of the shop's shoes are.
 * - «نایک وومرو یا نیوبالانس ۵۳۰ برای پیاده روی» is read by somebody choosing
 *   a trainer to walk and move in; the sport-sneaker page and the instalment
 *   page are the next two things that reader looks for.
 */
return new class extends Migration
{
    private const LINKS = [
        'ست-کردن-کتونی-روشن-با-لباس-روزمره' => [
            ['label' => 'آدیداس سامبا را با چه بپوشیم', 'path' => '/articles/آدیداس-سامبا-را-با-چه-بپوشیم'],
        ],
        'نایک-وومرو-یا-نیوبالانس-۵۳۰-برای-پیاده-روی' => [
            ['label' => 'کفش ورزشی زنانه', 'path' => '/collections/sport-sneakers'],
            ['label' => 'خرید قسطی کفش و کتونی', 'path' => '/installments'],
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
