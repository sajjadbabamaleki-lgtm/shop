<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * An article for the deploy of the model pages, 2026-12-09: Nike Vomero or
 * New Balance 530 for walking.
 *
 * Search Console, 28 days to 2026-12-07: «نایک وومرو» at position 5 with no
 * click, and the shop's own walking-trainer page (`/collections/walking-
 * sneakers`) and the new `/collections/nike-vomero` have nothing written that
 * compares the two shoes a shopper is choosing between. It links to both.
 *
 * Queued on **the first free day from tomorrow, at 10:00 Tehran** — the daily
 * run's rule — so it goes up the morning after the deploy unless an article
 * already holds that day, and never two on one day. No material, technology,
 * price, stock or size claim: these are the shop's colourways, described by
 * what a customer can see and feel.
 */
return new class extends Migration
{
    private const SLUG = 'نایک-وومرو-یا-نیوبالانس-۵۳۰-برای-پیاده-روی';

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

        while (in_array($at->toDateString(), $taken, true)) {
            $at->addDay();
        }

        $now = now();

        DB::table('articles')->insert([
            'slug' => self::SLUG,
            'title' => 'نایک وومرو یا نیوبالانس ۵۳۰؟ کدام برای پیاده‌روی بهتر است',
            'excerpt' => 'دو کتونی پرطرفدار با زیرهٔ نرم برای روزهایی که زیاد راه می‌روید؛ فرقشان در حس زیر پا، ظاهر، رنگ‌ها و انتخاب سایز.',
            'image' => null,
            'body' => trim(preg_replace('/^[ \t]+/m', '', <<<'TXT'
                اگر روزی چند ساعت سرپا هستید یا مسیر خانه تا کار را پیاده می‌روید، کفش تخت و ونس بعد از مدتی خسته‌تان می‌کند. نایک وومرو ۵ و نیوبالانس ۵۳۰ دو کتونی‌ای هستند که بیشتر از بقیه برای همین روزها انتخاب می‌شوند: هر دو زیرهٔ ضخیم و نرم دارند، رویه‌شان توری است و هوا را رد می‌کند، و ظاهرشان آن‌قدر اسپرت هست که با لباس روزمره هم جور شود.

                حس زیر پا
                وومرو زیرهٔ پرحجم‌تری دارد و قدم را نرم‌تر می‌گیرد؛ کسی که کفش «بالشتکی» دوست دارد معمولاً وومرو را راحت‌تر می‌داند. نیوبالانس ۵۳۰ زیرهٔ کمی سفت‌تر و پایدارتری دارد و حس سبک‌تری می‌دهد، که برای راه‌رفتن سریع و مسیرهای شهری خوشایند است.

                ظاهر و ست کردن
                وومرو ظاهری رترو و پرجزئیات دارد، با لایه‌های توری و تکه‌های براق روی رویه؛ با شلوار اسلش، جین گشاد و لباس ورزشی بیشتر دیده می‌شود. نیوبالانس ۵۳۰ ساده‌تر و کشیده‌تر است و با جین راسته، شلوار پارچه‌ای و مانتوی کوتاه هم راحت ست می‌شود.

                رنگ‌ها
                وومرو در ویکی پلاس در رنگ‌های سفید، مشکی، سرمه‌ای، قهوه‌ای و موکا هست؛ قهوه‌ای و موکا این روزها پرطرفدارترند و کثیفی را کمتر نشان می‌دهند. نیوبالانس ۵۳۰ رنگ‌های بیشتری دارد؛ از سفید و سفید نقره‌ای و سفید صورتی تا طوسی، نسکافه‌ای، سرمه‌ای و مشکی.

                کدام را بخرم؟
                اگر نرمی زیر پا برایتان مهم‌تر از همه چیز است و ظاهر اسپرت را دوست دارید، وومرو. اگر کفشی سبک و همه‌جایی می‌خواهید که با لباس اداری هم کنار بیاید و حق انتخاب رنگ بیشتری داشته باشید، نیوبالانس ۵۳۰.

                انتخاب سایز
                طول پایتان را عصر اندازه بگیرید، چون پا در طول روز کمی بزرگ‌تر می‌شود، و با جدول سایز ویکی پلاس مقایسه کنید. برای کفش پیاده‌روی بهتر است جلوی انگشت‌ها کمی جا باشد؛ اگر بین دو سایز افتادید، سایز بزرگ‌تر را بگیرید.

                همهٔ رنگ‌های وومرو و کتونی‌های پیاده‌روی ویکی پلاس را از پیوندهای پایین همین صفحه می‌توانید ببینید.
                TXT)),
            'quote' => null,
            'quote_by' => null,
            'gallery' => null,
            'tags' => json_encode(['نایک وومرو', 'نیوبالانس ۵۳۰', 'کتونی پیاده‌روی', 'راهنمای خرید'], JSON_UNESCAPED_UNICODE),
            'shop_links' => json_encode([
                ['label' => 'همهٔ رنگ‌های نایک وومرو', 'path' => '/collections/nike-vomero'],
                ['label' => 'کتونی‌های پیاده‌روی', 'path' => '/collections/walking-sneakers'],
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
