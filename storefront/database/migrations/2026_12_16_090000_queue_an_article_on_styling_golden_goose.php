<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * «کتونی گلدن گوس با چه بپوشیم» — from the daily SEO run of 2026-12-16.
 *
 * The live sitemap that morning listed seven Golden Goose sneakers — navy,
 * pink, grey, red, brown, nescafé and black — and a brand page for them; no
 * article was about them beyond one passing mention in the light-sneakers
 * piece. This one answers what people type about them: what to wear them
 * with, and which colour to pick.
 *
 * Queued on the first Saturday, Monday or Wednesday from tomorrow that no
 * article holds, at 10:00 Tehran (the three-a-week rule of 2026-12-09). It
 * names only the colours on sale that day and the star on the side that the
 * shop's own descriptions mention; nothing about the upper's material, no
 * price, no stock and nothing about size beyond «سایزبندی استاندارد است».
 */
return new class extends Migration
{
    private const SLUG = 'کتونی-گلدن-گوس-با-چه-بپوشیم';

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
            'title' => 'کتونی گلدن گوس با چه بپوشیم؟ ست‌های زنانه برای هر رنگ',
            'excerpt' => 'چند ست ساده و روزمره با کتونی گلدن گوس، اینکه هر رنگش با چه لباسی جور می‌شود و چطور ستارهٔ کنارش را در ست دیده‌شدنی نگه داریم.',
            'image' => null,
            'body' => trim(preg_replace('/^[ \t]+/m', '', <<<'TXT'
                کتونی گلدن گوس را بیشتر از هر چیز با ستارهٔ کنارش می‌شناسند؛ یک کتونی ساق کوتاه با ظاهری ساده که همین ستاره به آن شخصیت می‌دهد. چون خود کفش جزئیات چشم‌گیری دارد، ست کردنش ساده‌تر از آن است که به نظر می‌رسد: لباس هرچه ساده‌تر باشد، کفش بهتر دیده می‌شود.

                با جین: ست همیشگی
                شلوار جین راسته یا مام‌استایل که پایینش کمی بالاتر از مچ تمام شود، بهترین همراه این کتونی است، چون ستاره و پاشنه کامل دیده می‌شوند. اگر پاچه بلند است، یک یا دو تا تا بزنید. یک تی‌شرت یا بلوز ساده سفید، کرم یا طوسی کافی است؛ برای هوای سرد یک پالتو یا کت بلند روی همین ست هم خوب درمی‌آید.

                با شلوار پارچه‌ای و کت: برای بیرون رفتن رسمی‌تر
                شلوار پارچه‌ای راسته به رنگ روشن یا تیره، با یک کت تک یا بلیزر، ترکیب کلاسیک و کتونی را می‌سازد که این روزها برای سر کار یا یک قرار عصرانه زیاد دیده می‌شود. در این ست رنگ‌های آرام کفش، مثل مشکی، طوسی، سرمه‌ای و نسکافه‌ای، طبیعی‌تر می‌نشینند.

                با دامن و پیراهن
                دامن میدی یا پیراهن بلند با کتونی گلدن گوس ظاهری راحت و جوان‌تر می‌سازد. در پاییز و زمستان جوراب ساقه‌بلند یا جوراب شلواری ساده زیر دامن بپوشید تا کفش از لباس جدا نیفتد.

                هر رنگ با چه لباسی؟
                مشکی و طوسی تقریباً با همه چیز جور می‌شوند و برای کسی که اولین گلدن گوسش را می‌خرد کم‌ریسک‌ترند. سرمه‌ای کنار جین آبی یکدست به نظر می‌رسد. قهوه‌ای و نسکافه‌ای با رنگ‌های گرم مثل بژ، کرم، شتری و سبز زیتونی، و با بافت‌های زمستانی، ست می‌شوند. صورتی و قرمز خودشان نقطهٔ رنگی ست هستند؛ آن‌ها را کنار لباس تک‌رنگ و خنثی مثل سفید، کرم یا مشکی بپوشید و رنگ دیگری را به ست اضافه نکنید.

                چند نکتهٔ کوچک
                جوراب کوتاه یا جوراب مچی بپوشید تا خط مچ تمیز دیده شود. اگر کیف یا کمربندتان رنگی است، رنگ کفش را با همان هماهنگ کنید تا ست یکپارچه شود. و برای تمیز نگه داشتن لبهٔ زیره، بعد از هر بار پوشیدن با یک دستمال نم‌دار پاکش کنید.

                سایز
                سایزبندی در ویکی پلاس استاندارد است؛ همان سایزی را که معمولاً می‌پوشید انتخاب کنید و اگر بین دو سایز هستید، راهنمای سایز را ببینید یا با پشتیبانی تماس بگیرید.

                همهٔ رنگ‌های کتونی گلدن گوس را در صفحهٔ گلدن گوس ویکی پلاس می‌توانید ببینید.
                TXT)),
            'quote' => null,
            'quote_by' => null,
            'gallery' => null,
            'tags' => json_encode(['گلدن گوس', 'کتونی زنانه', 'ست کردن', 'راهنمای خرید'], JSON_UNESCAPED_UNICODE),
            'shop_links' => json_encode([
                ['label' => 'همهٔ گلدن گوس‌ها', 'path' => '/brands/golden-goose'],
                ['label' => 'کتونی زنانه', 'path' => '/categories/sneaker'],
                ['label' => 'ست کردن کتونی روشن', 'path' => '/articles/ست-کردن-کتونی-روشن-با-لباس-روزمره'],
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
