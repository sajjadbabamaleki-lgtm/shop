<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * «کانورس ال استار» — from the daily SEO run of 2026-12-14.
 *
 * The live sitemap that morning listed 22 All Stars, twelve high and ten low,
 * in colours from white and black to pistachio, jade and brick; no article
 * was about them. This one answers the two questions people type — high or
 * low, and what to wear them with — and sends them to the brand and to the
 * high-top page.
 *
 * Queued on the first Saturday, Monday or Wednesday from tomorrow that no
 * article holds, at 10:00 Tehran (the three-a-week rule of 2026-12-09). The
 * colours named are the ones on sale that day; nothing about the upper's
 * material, no price, no stock and nothing about size beyond the shop's own
 * «سایزبندی استاندارد است».
 */
return new class extends Migration
{
    private const SLUG = 'کانورس-ال-استار-ساق-بلند-یا-ساق-کوتاه';

    /** Carbon's dayOfWeek: Saturday 6, Monday 1, Wednesday 3. */
    private const DAYS = [6, 1, 3];

    public function up(): void
    {
        if (DB::table('articles')->where('slug', self::SLUG)->exists()) {
            return;
        }

        $taken = DB::table('articles')
            ->whereNotNull('published_at')
            ->pluck('published_at')
            ->map(fn ($at) => now()->parse($at)->setTimezone('Asia/Tehran')->toDateString())
            ->all();

        $at = now('Asia/Tehran')->addDay()->setTime(10, 0);

        while (! in_array($at->dayOfWeek, self::DAYS, true) || in_array($at->toDateString(), $taken, true)) {
            $at->addDay();
        }

        $now = now();

        DB::table('articles')->insert([
            'slug' => self::SLUG,
            'title' => 'کانورس ال استار ساق بلند یا ساق کوتاه؟ انتخاب و ست کردن',
            'excerpt' => 'تفاوت ال استار ساق بلند و ساق کوتاه، اینکه هر کدام با چه لباسی بهتر است و چطور از میان رنگ‌هایش انتخاب کنیم.',
            'image' => null,
            'body' => trim(preg_replace('/^[ \t]+/m', '', <<<'TXT'
                کانورس ال استار از آن کفش‌هایی است که شکلش را همه می‌شناسند: پنجهٔ گرد، زیره و لبهٔ سفید، و طرحی که سال‌هاست تقریباً عوض نشده. همین سادگی است که آن را با این همه لباس جور می‌کند. سؤال اصلی معمولاً این است که ساق بلندش را بخریم یا ساق کوتاهش را.

                ساق بلند: برای وقتی که کفش باید دیده شود
                ال استار ساق بلند روی مچ می‌نشیند و در ست بیشتر به چشم می‌آید. با شلوار جین جذب یا راسته‌ای که پایینش روی کفش جمع نشود، با دامن و جوراب شلواری در پاییز، یا با شلوار کارگو که پایینش داخل کفش برود خوب درمی‌آید. اگر پاچهٔ شلوار پهن است و روی کفش می‌افتد، بخش بلند ساق دیده نمی‌شود و فرقی با ساق کوتاه نمی‌کند.

                ساق کوتاه: برای هر روز و هوای گرم‌تر
                ال استار ساق کوتاه سبک‌تر به نظر می‌رسد و با تقریباً هر شلواری جور می‌شود، از جین گشاد و شلوار پارچه‌ای تا شلوارک و دامن در تابستان. پوشیدن و درآوردنش هم ساده‌تر است، و برای کسی که اولین ال استارش را می‌خرد انتخاب کم‌ریسک‌تری است.

                رنگ را چطور انتخاب کنیم؟
                مشکی و سفید پایهٔ همهٔ ست‌ها هستند؛ مشکی کمتر کثیفی را نشان می‌دهد و سفید به ست روشن و تابستانی می‌آید. کرم و شتری با لباس‌های گرم مثل قهوه‌ای، بژ و سبز زیتونی ست می‌شوند. سرمه‌ای با جین تقریباً همیشه درست درمی‌آید. اگر یک کفش رنگی می‌خواهید که خودش نقطهٔ اصلی ست باشد، قرمز، زرشکی، صورتی، پسته‌ای، یشمی یا آبی آسمانی را کنار لباس ساده و تک‌رنگ بپوشید.

                بند را چطور ببندیم؟
                ال استار را می‌شود معمولی بست، یا برای ساق بلند بند را تا بالا نبست و دو سه سوراخ آخر را باز گذاشت تا ساق کمی باز بماند. بعضی‌ها بند را داخل کفش می‌گذارند تا شبیه کفش بی‌بند شود؛ برای ساق کوتاه و پیاده‌روی کوتاه راحت است.

                نگهداری
                لبهٔ سفید زیره زود رنگ می‌گیرد؛ با یک مسواک نرم و کمی آب و صابون ملایم تمیزش کنید و کفش را دور از حرارت مستقیم خشک کنید. راهنمای کامل تمیز کردن کتونی و ونس هم به‌زودی در مقاله‌های ویکی پلاس منتشر می‌شود.

                سایز
                سایزبندی در ویکی پلاس استاندارد است؛ همان سایزی را که معمولاً می‌پوشید انتخاب کنید و اگر بین دو سایز هستید، راهنمای سایز را ببینید یا با پشتیبانی تماس بگیرید.

                همهٔ رنگ‌های ال استار ساق بلند و ساق کوتاه را در صفحهٔ کانورس ویکی پلاس می‌توانید ببینید.
                TXT)),
            'quote' => null,
            'quote_by' => null,
            'gallery' => null,
            'tags' => json_encode(['کانورس', 'ال استار', 'ونس', 'ست کردن', 'راهنمای خرید'], JSON_UNESCAPED_UNICODE),
            'shop_links' => json_encode([
                ['label' => 'همهٔ کانورس‌ها', 'path' => '/brands/converse'],
                ['label' => 'کتونی و ونس ساق بلند', 'path' => '/collections/high-top-sneakers'],
                ['label' => 'ونس زنانه', 'path' => '/collections/vans'],
                ['label' => 'راهنمای سایز', 'path' => '/size-guide'],
            ], JSON_UNESCAPED_UNICODE),
            'status' => 'published',
            'published_at' => $at->utc(),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        DB::table('articles')->where('slug', self::SLUG)->delete();
    }
};
