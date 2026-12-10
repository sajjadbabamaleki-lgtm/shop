<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Daily SEO run, 2026-12-10: how to wear the Adidas Samba.
 *
 * «ست سامبا» and «سامبا رو با چی بپوشیم» are what people type about the model
 * the shop carries in the most colourways (thirteen live on the day this was
 * written, plus seven of the Samba sandal), and nothing on the shop answered
 * it: `/collections/adidas-samba` lists the shoes and the light-sneaker guide
 * is about white trainers in general.
 *
 * From 2026-12-09 articles go up **three times a week — Saturday, Monday and
 * Wednesday, 10:00 Tehran** — at the client's request, for quality. So this is
 * queued on the first of those days from tomorrow that no article holds. No
 * material, price, stock or size claim: the colours are the ones in the live
 * product names, and «لمه» is the shop's own word for the metallic ones.
 */
return new class extends Migration
{
    private const SLUG = 'آدیداس-سامبا-را-با-چه-بپوشیم';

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
            'title' => 'آدیداس سامبا را با چه بپوشیم؟ ست‌های زنانه برای هر رنگ',
            'excerpt' => 'سامبا با جین، دامن، مانتو و لباس ورزشی؛ این‌که هر رنگش با چه جور می‌شود و کدام برای مهمانی مناسب‌تر است.',
            'image' => null,
            'body' => trim(preg_replace('/^[ \t]+/m', '', <<<'TXT'
                آدیداس سامبا کفشی است که این روزها تقریباً با هر لباسی دیده می‌شود: کشیده و کم‌ارتفاع، با سه خط کنار رویه و پنجه‌ای باریک که پا را ظریف‌تر نشان می‌دهد. همین ظاهر ساده است که آن را هم با لباس اسپرت جور می‌کند و هم با لباسی که کمی رسمی‌تر است. در ادامه چند ست آسان و این‌که هر رنگ سامبا با چه بهتر دیده می‌شود.

                با جین گشاد یا راسته
                رایج‌ترین ست سامبا همین است. جین گشادی که روی کفش بنشیند و فقط پنجه و سه خط کنارش پیدا باشد، ظاهری راحت و امروزی می‌سازد. اگر جین راسته می‌پوشید، پاچه را یک بار تا بزنید تا مچ پا کمی دیده شود؛ سامبا کفش کوتاهی است و با مچ پیدا، پا کشیده‌تر به نظر می‌آید.

                با دامن و پیراهن
                سامبا با دامن بلند یا میدی هم خوب جور می‌شود و به لباس حال‌وهوای روزمره می‌دهد. با دامن روشن، سامبای سفید یا کرم قهوه‌ای را امتحان کنید؛ با دامن تیره، سامبای مشکی یا سرمه‌ای.

                با مانتو و لباس بیرون
                برای بیرون رفتن روزانه، مانتوی کوتاه یا بلند با شلوار پارچه‌ای راسته و سامبای ساده ترکیبی مرتب و راحت است. رنگ کفش را با یکی از رنگ‌های شال، کیف یا خود مانتو هماهنگ کنید تا ست یکدست دیده شود.

                با لباس ورزشی
                شلوار اسلش، سویشرت و سامبا ستی است که برای پیاده‌روی کوتاه و کارهای روزمره هم راحت است و هم مرتب. در این ست رنگ‌های پررنگ‌تر مثل قرمز یا سفید قرمز جلوه بیشتری دارند.

                هر رنگ با چه
                سفید مشکی: همه‌کاره‌ترین رنگ؛ با جین آبی، شلوار مشکی و تقریباً هر مانتویی جور می‌شود.
                مشکی و سرمه‌ای: برای کسی که کفش کم‌حاشیه و کم‌لک می‌خواهد؛ با لباس تیره یکدست و با جین روشن متضاد و جذاب.
                قرمز و سفید قرمز: نقطهٔ رنگی لباس؛ بقیهٔ ست را ساده و خنثی نگه دارید، مثلاً جین و تی‌شرت سفید.
                قهوه‌ای، کرم قهوه‌ای و نسکافه‌ای سرمه‌ای: رنگ‌های گرم پاییز و زمستان؛ با کرم، شتری، قهوه‌ای و سبز زیتونی خوب می‌نشینند.
                سفید صورتی و سفید آبی روشن: ملایم و دخترانه؛ با جین روشن و لباس‌های رنگ پاستلی.
                مدل‌های لمه (سفید طلایی، سفید نقره‌ای و سفید مشکی): براقی کنار کفش آن را برای مهمانی‌های دوستانه و شب‌ها هم مناسب می‌کند؛ با لباس ساده و یک تکهٔ براق دیگر، مثل کیف یا گوشواره، ست کنید.

                سامبا برای تابستان
                اگر شکل سامبا را دوست دارید ولی برای روزهای گرم کفش باز می‌خواهید، صندل سامبا چسبی همان حال‌وهوا را دارد و در چند رنگ هست.

                انتخاب سایز
                سایزبندی استاندارد است. طول پایتان را عصر اندازه بگیرید و با جدول سایز ویکی پلاس مقایسه کنید؛ اگر بین دو سایز افتادید، سایز بزرگ‌تر را بگیرید.

                همهٔ رنگ‌های سامبا و صندل سامبای ویکی پلاس را از پیوندهای پایین همین صفحه می‌توانید ببینید.
                TXT)),
            'quote' => null,
            'quote_by' => null,
            'gallery' => null,
            'tags' => json_encode(['آدیداس سامبا', 'ست کردن کفش', 'کتونی زنانه', 'راهنمای استایل'], JSON_UNESCAPED_UNICODE),
            'shop_links' => json_encode([
                ['label' => 'همهٔ رنگ‌های آدیداس سامبا', 'path' => '/collections/adidas-samba'],
                ['label' => 'صندل سامبا', 'path' => '/collections/samba-sandals'],
                ['label' => 'کتونی‌های آدیداس', 'path' => '/brands/adidas'],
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
