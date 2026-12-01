<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The words a search engine shows for each brand page and section page, written
 * against the live catalogue as it was read from the sitemap on 2026-12-01:
 * Nike (V2K, Vomero 5, Air Force 1), Jordan (Air Jordan 1 Low and High,
 * Travis Scott), New Balance (530), Golden Goose, On Running; and the five
 * open sections.
 *
 * **It only fills a blank.** `/admin/seo` is where the shop writes these, and a
 * sentence somebody typed there is theirs — so a column that already holds
 * text is left alone, and a slug this database does not have is skipped (the
 * suite's catalogue is not the live one). Nothing here claims what the shop has
 * not said: no «اصل», no prices, no stock — only the models that are on sale,
 * nationwide delivery and instalments, which the checkout really offers.
 */
return new class extends Migration
{
    private const BRANDS = [
        'nike' => 'خرید کتونی نایک زنانه از ویکی پلاس: مدل‌های نایک وی‌تو‌کی (V2K)، وومرو ۵ و ایرفورس ۱ در رنگ‌های متنوع، با ارسال به سراسر ایران و امکان خرید اقساطی.',
        'jordan' => 'خرید کتونی نایک جردن وان زنانه از ویکی پلاس: ایر جردن ۱ ساق کوتاه و ساق بلند و جردن تراویس اسکات در رنگ‌های متنوع، با ارسال به سراسر ایران و خرید اقساطی.',
        'new-balance' => 'خرید کتونی نیوبالانس ۵۳۰ زنانه از ویکی پلاس در رنگ‌های سفید، مشکی، طوسی، سرمه‌ای و نسکافه‌ای، با ارسال به سراسر ایران و امکان خرید اقساطی.',
        'golden-goose' => 'خرید کتونی گلدن گوس زنانه از ویکی پلاس در رنگ‌های صورتی، قرمز، مشکی، طوسی، سرمه‌ای و نسکافه‌ای، با ارسال به سراسر ایران و امکان خرید اقساطی.',
        'on' => 'خرید کتونی آن رانینگ (On Running) زنانه از ویکی پلاس در رنگ‌های مشکی، طوسی، سرمه‌ای، آبی، کرم و صورتی، با ارسال به سراسر ایران و امکان خرید اقساطی.',
    ];

    private const SECTIONS = [
        'sneaker' => [
            'خرید کتونی و ونس زنانه',
            'خرید کتونی و ونس زنانه از ویکی پلاس: نایک جردن، وومرو و وی‌تو‌کی، نیوبالانس ۵۳۰، آدیداس سامبا، کانورس و گلدن گوس، با ارسال به سراسر ایران و خرید اقساطی.',
        ],
        'boot' => [
            'خرید بوت، نیم‌بوت و چکمه زنانه',
            'خرید بوت و نیم‌بوت زنانه و چکمه بلند از ویکی پلاس: بوت پاشنه‌دار، نیم‌ساق کشی، پشت‌زیپ و چکمه زارا، با ارسال به سراسر ایران و امکان خرید اقساطی.',
        ],
        'sandal' => [
            'خرید صندل و اسلیپر زنانه',
            'خرید صندل و اسلیپر زنانه از ویکی پلاس: صندل آدیداس سامبا، صندل حبابی، صندل توری و انگشتی و اسلیپر حصیری، با ارسال به سراسر ایران و خرید اقساطی.',
        ],
        'college' => [
            'خرید کفش کالج زنانه',
            'خرید کفش کالج زنانه از ویکی پلاس: کالج بافتی و کالج قفل‌دار در رنگ‌های مشکی، قهوه‌ای، سرمه‌ای و نسکافه‌ای، با ارسال به سراسر ایران و امکان خرید اقساطی.',
        ],
        'majlesi' => [
            'خرید کفش و صندل مجلسی زنانه',
            'خرید کفش و صندل مجلسی زنانه از ویکی پلاس: صندل عروسی توری، صندل نگین‌دار و مدل‌های مجلسی برای مهمانی، با ارسال به سراسر ایران و امکان خرید اقساطی.',
        ],
    ];

    public function up(): void
    {
        foreach (self::BRANDS as $slug => $description) {
            DB::table('brands')->where('slug', $slug)
                ->where(fn ($q) => $q->whereNull('description')->orWhere('description', ''))
                ->update(['description' => $description, 'updated_at' => now()]);
        }

        foreach (self::SECTIONS as $slug => [$title, $description]) {
            DB::table('categories')->where('slug', $slug)
                ->where(fn ($q) => $q->whereNull('seo_title')->orWhere('seo_title', ''))
                ->update(['seo_title' => $title, 'updated_at' => now()]);

            DB::table('categories')->where('slug', $slug)
                ->where(fn ($q) => $q->whereNull('seo_description')->orWhere('seo_description', ''))
                ->update(['seo_description' => $description, 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        // Nothing: once written, the words are the shop's to edit in /admin/seo.
    }
};
