<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * «کالاهای آزمایشی رو هم حذف میکنیم چون نیازش نداریم» (2026-12-01).
 *
 * Seven products the shop made to try its payment gateways, read off the live
 * site that morning from a runner: listed in «مجلسی», in the sitemap and in
 * the feed, at prices no shoe has. Three are this repository's own
 * (`MakeDemoProduct::SLUG` and the two from `put_two_test_items_on_the_shop`);
 * four were typed in the panel — «تستی», «تستی پنجم», «محصول», «محصول۲».
 *
 * **Deleted, not retired**, the way the five setup shoes were: everything that
 * points at a product cascades, and an order that bought one keeps its line —
 * `order_items.variant_id` is null-on-delete and the line carries its own title,
 * price and quantity (`TheSetupShoesAreGoneForGoodTest` is the measurement).
 *
 * **A row goes only when its slug *and* its title both match**, folded. A slug
 * like `mhsol` («محصول») is exactly the kind a real product could be given
 * later; matching the title too means this can only ever remove the test item
 * that was measured, and runs as a no-op anywhere else, the suite included.
 */
return new class extends Migration
{
    private const ITEMS = [
        'vp-test-item' => 'کالای آزمایشی، لطفاً نخرید',
        'vp-test-item-a' => 'کالای آزمایشی ۱، لطفاً نخرید',
        'vp-test-item-b' => 'کالای آزمایشی ۲ (تخفیف‌دار)، لطفاً نخرید',
        'tsty' => 'تستی',
        'tsty-pngm' => 'تستی پنجم',
        'mhsol' => 'محصول',
        'mhsol-2' => 'محصول۲',
    ];

    public function up(): void
    {
        $ids = DB::table('products')
            ->whereIn('slug', array_keys(self::ITEMS))
            ->get(['id', 'slug', 'title'])
            ->filter(fn ($row) => fold_persian(trim((string) $row->title)) === fold_persian(self::ITEMS[$row->slug]))
            ->pluck('id');

        if ($ids->isNotEmpty()) {
            DB::table('products')->whereIn('id', $ids)->delete();
        }
    }

    public function down(): void
    {
        // A deleted test item is not put back.
    }
};
