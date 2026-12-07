<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * One more guide article, from the daily SEO run of 2026-12-07: college shoes.
 *
 * The section `/categories/college` is open and sells two models in four
 * colours each («کالج بافتی», «کالج قفل و دایره» — read off the live sitemap
 * that morning), and none of the shop's articles is about them. It is queued
 * **a week after the last article already waiting**, so the one-a-week rhythm
 * the shop asked for («هفته یه دونش رو منتشر کنی») carries on rather than two
 * going up on one day. No material, price, stock or size claim beyond the
 * shop's own «سایزبندی استاندارد است».
 *
 * Skipped when the slug exists, like every article migration before it.
 */
return new class extends Migration
{
    private const SLUG = 'کفش-کالج-زنانه-با-چه-لباسی-ست-کنیم';

    public function up(): void
    {
        if (DB::table('articles')->where('slug', self::SLUG)->exists()) {
            return;
        }

        $last = DB::table('articles')->where('status', 'published')->max('published_at');
        $tomorrow = now('Asia/Tehran')->addDay()->setTime(10, 0)->utc();
        $at = $last && now()->parse($last)->isAfter(now())
            ? now()->parse($last)->addWeek()
            : $tomorrow;

        $now = now();

        DB::table('articles')->insert([
            'slug' => self::SLUG,
            'title' => 'کفش کالج زنانه چیست و با چه لباسی ست کنیم؟',
            'excerpt' => 'کالج کفشی بی‌بند، راحت و مرتب است که هم با لباس رسمی جور می‌شود هم با لباس روزمره؛ چند ترکیب ساده برای پاییز و زمستان.',
            'image' => null,
            'body' => trim(preg_replace('/^[ \t]+/m', '', <<<'TXT'
                کفش کالج یا لوفر، کفشی بی‌بند و تخت است که پا راحت داخلش می‌رود و ظاهری مرتب دارد. همین دو ویژگی آن را یکی از کاربردی‌ترین کفش‌های زنانه کرده: برای محل کار به اندازهٔ کافی رسمی است و برای دانشگاه و بیرون رفتن به اندازهٔ کافی راحت.

                کالج بافتی یا کالج با سگک؟
                کالج بافتی رویه‌ای با طرح بافت دارد و حس نرم‌تر و غیررسمی‌تری می‌دهد؛ برای ست‌های روزمره و جین انتخاب خوبی است. کالج قفل و دایره یک تزئین فلزی روی رویه دارد که ظاهر را رسمی‌تر و شیک‌تر می‌کند؛ کنار شلوار پارچه‌ای و مانتوی اداری بیشتر به چشم می‌آید.

                با شلوار پارچه‌ای و مانتوی ساده
                شلوار پارچه‌ای راسته یا دمپا گشاد با یک کالج مشکی یا قهوه‌ای، ترکیبی همیشگی برای محل کار است. اگر لباس تیره است، کالج قهوه‌ای یا نسکافه‌ای کمی گرما به ست اضافه می‌کند.

                با جین
                جین راسته یا مام‌استایل که پایینش کمی بالاتر از مچ تمام شود، کالج را خوب نشان می‌دهد. یک بافت یا پیراهن ساده هم کافی است تا ست کامل شود.

                با دامن و جوراب شلواری
                در پاییز و زمستان، دامن میدی یا بلند با جوراب شلواری تیره و کالج مشکی، ظاهری مرتب و گرم می‌سازد.

                رنگ را چطور انتخاب کنیم؟
                مشکی با همه چیز جور می‌شود و برای اولین کالج انتخاب امنی است. قهوه‌ای، نسکافه‌ای و موکا با رنگ‌های گرم مثل کرم، بژ و شتری بهتر ست می‌شوند. سرمه‌ای برای کسانی است که لباس آبی و طوسی زیاد می‌پوشند.

                انتخاب سایز
                کالج بند ندارد، پس باید از اول اندازه باشد. سایزبندی در ویکی پلاس استاندارد است؛ همان سایزی را که همیشه می‌پوشید انتخاب کنید و اگر مطمئن نیستید، راهنمای سایز را ببینید یا با پشتیبانی تماس بگیرید.

                همهٔ مدل‌ها و رنگ‌های کالج را در بخش کالج ویکی پلاس می‌توانید ببینید.
                TXT)),
            'quote' => null,
            'quote_by' => null,
            'gallery' => null,
            'tags' => json_encode(['کالج', 'ست کردن', 'راهنمای خرید'], JSON_UNESCAPED_UNICODE),
            'shop_links' => json_encode([
                ['label' => 'همهٔ کفش‌های کالج', 'path' => '/categories/college'],
                ['label' => 'راهنمای سایز', 'path' => '/size-guide'],
            ], JSON_UNESCAPED_UNICODE),
            'status' => 'published',
            'published_at' => $at,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        DB::table('articles')->where('slug', self::SLUG)->delete();
    }
};
