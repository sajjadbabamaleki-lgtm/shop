<?php

use App\Support\Catalogue\BrandByName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * 130 of the 198 shoes on the live shop belonged to no brand on 2026-12-04 —
 * Google's own test of a Samba page listed every field but `brand`. Three of
 * the makers behind them are unambiguous in the names (Adidas, Converse,
 * Puma), so they get a row here; and every product added since the 07 Sept
 * pass (`read_the_brand_off_every_product_name`) is read again, which is what
 * catches «جردن ساق بلند …» and the Air Forces.
 *
 * Fashion labels in a name (Zara, Fendi, Bershka, Tommy, Polo, Louboutin)
 * are deliberately not made brands here: the shop has not said whether it
 * wants a brand page for them. The home page's strip is untouched — it draws
 * only the brands named in `placeholders.brand_strip`.
 *
 * Only fills blanks, like the pass before it; a brand chosen in the panel
 * survives. Each description says what the shop sells and nothing it has not
 * said — no «اصل».
 */
return new class extends Migration
{
    private const BRANDS = [
        ['adidas', 'آدیداس', 'Adidas', 'خرید کتونی، ونس و صندل آدیداس سامبا زنانه از ویکی پلاس در رنگ‌های متنوع، با ارسال به سراسر ایران و امکان خرید اقساطی.'],
        ['converse', 'کانورس', 'Converse', 'خرید ونس کانورس ال استار زنانه ساق بلند و ساق کوتاه از ویکی پلاس در رنگ‌های متنوع، با ارسال به سراسر ایران و امکان خرید اقساطی.'],
        ['puma', 'پوما', 'Puma', 'خرید کتونی پوما زنانه از ویکی پلاس در رنگ‌های متنوع، با ارسال به سراسر ایران و امکان خرید اقساطی.'],
    ];

    public function up(): void
    {
        $position = (int) DB::table('brands')->max('position');

        foreach (self::BRANDS as [$slug, $name, $latin, $description]) {
            if (DB::table('brands')->where('slug', $slug)->exists()) {
                continue;
            }

            DB::table('brands')->insert([
                'slug' => $slug,
                'name' => $name,
                'name_latin' => $latin,
                'description' => $description,
                'logo_path' => null,
                'position' => ++$position,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        BrandByName::run();
    }

    public function down(): void
    {
        // Deliberately empty, as the pass before it: a brand corrected in the
        // panel since is worth more than an exact undo.
    }
};
