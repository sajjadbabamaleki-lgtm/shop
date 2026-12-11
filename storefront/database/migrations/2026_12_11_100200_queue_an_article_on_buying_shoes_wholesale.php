<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * «خرید عمده کفش زنانه» — the client asked on 2026-12-11 for wholesale to be
 * worked on for search. `/wholesale` was rewritten the same day; this is the
 * article that answers the question a boutique owner types before they look
 * for a supplier, and links to it.
 *
 * Queued on the first Saturday, Monday or Wednesday from tomorrow that no
 * article holds, at 10:00 Tehran (the three-a-week rule of 2026-12-09). No
 * price, no minimum order, no size run: the catalogue has no wholesale tier,
 * and the shop has stated neither a minimum nor which sizes sell.
 */
return new class extends Migration
{
    private const SLUG = 'راهنمای-خرید-عمده-کفش-زنانه-برای-بوتیک';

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
            'title' => 'راهنمای خرید عمده کفش زنانه برای بوتیک و فروش اینترنتی',
            'excerpt' => 'کدام مدل‌ها را بیاورید، رنگ‌ها را چطور بچینید، فصل را چطور جلو بخرید و خرید عمده از ویکی پلاس چطور انجام می‌شود.',
            'image' => null,
            'body' => trim(preg_replace('/^[ \t]+/m', '', <<<'TXT'
                اگر بوتیک کفش دارید یا در اینستاگرام و فروشگاه اینترنتی کفش می‌فروشید، بیشترین سود و کمترین دردسر از انتخاب درست مدل و رنگ در خرید عمده می‌آید. کفشی که سه ماه در قفسه بماند، سرمایه را نگه می‌دارد؛ کفشی که در دو هفته تمام شود، بار دوم سفارش داده می‌شود. چند نکته که پیش از هر خرید عمده به کارتان می‌آید.

                مدل‌های همیشگی و مدل‌های فصل
                بخشی از سفارش را به مدل‌هایی بدهید که در همهٔ فصل‌ها فروش می‌روند؛ کتونی‌هایی مثل جردن وان، آدیداس سامبا، نیوبالانس ۵۳۰ و کانورس ال استار که مشتری با اسمشان دنبالشان می‌گردد. بخش دیگر را به کالای فصل بدهید: بوت، نیم‌بوت و چکمه برای پاییز و زمستان، صندل و اسلیپر برای بهار و تابستان، و کفش و صندل مجلسی برای فصل عروسی‌ها.

                چیدن رنگ‌ها
                رنگ‌های خنثی مثل مشکی، سفید، کرم و قهوه‌ای فروش آرام و پیوسته دارند و کمتر روی دست می‌مانند. رنگ‌های پررنگ مثل قرمز، زرشکی و صورتی برای مناسبت‌ها و ویترین خوب‌اند؛ از آن‌ها کمتر بیاورید و بیشتر جلوی چشم بگذارید. از هر مدل دو سه رنگ داشتن معمولاً بهتر از یک رنگ در تعداد زیاد است، چون مشتری دوست دارد انتخاب کند.

                خرید فصل را جلو بیندازید
                کالای فصل را چند هفته پیش از شروع فصل سفارش بدهید تا وقتی تقاضا بالا می‌رود، قفسه پر باشد. آخر فصل هم سفارش تازه ندهید؛ همان موجودی را با تخفیف بفروشید و جا را برای فصل بعد باز کنید.

                سایز
                سایزبندی استاندارد است. برای هر مدل بازه‌ای از سایزها بیاورید و فروش هفته‌های اول را ببینید؛ سفارش دوم را با همان چیزی که مشتری‌های خودتان خریده‌اند تنظیم کنید.

                برای فروش اینترنتی
                عکس واضح از زاویهٔ کنار و روبه‌رو، اسم دقیق مدل و رنگ، و جدول سایز، سؤال‌های تکراری مشتری را کم می‌کند و مرجوعی را پایین می‌آورد.

                خرید عمده از ویکی پلاس
                همهٔ مدل‌هایی که در فروشگاه ویکی پلاس می‌بینید را می‌شود عمده خرید. قیمت عمده روی سایت نوشته نمی‌شود، چون به مدل، تعداد و موجودی همان زمان بستگی دارد. در صفحهٔ خرید عمده بنویسید چه مدل‌هایی و چه تعدادی می‌خواهید، یا مستقیم تماس بگیرید؛ همکاران ما قیمت و موجودی سایزها را می‌گویند. مراجعهٔ حضوری در تهران فقط برای خرید عمده است و زمانش در تماس هماهنگ می‌شود، و سفارش به همهٔ شهرهای ایران ارسال می‌شود.
                TXT)),
            'quote' => null,
            'quote_by' => null,
            'gallery' => null,
            'tags' => json_encode(['خرید عمده کفش', 'کفش زنانه', 'بوتیک', 'فروش اینترنتی'], JSON_UNESCAPED_UNICODE),
            'shop_links' => json_encode([
                ['label' => 'خرید عمده', 'path' => '/wholesale'],
                ['label' => 'ونس و کتونی', 'path' => '/categories/sneaker'],
                ['label' => 'بوت و نیم‌بوت', 'path' => '/categories/boot'],
                ['label' => 'صندل', 'path' => '/categories/sandal'],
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
