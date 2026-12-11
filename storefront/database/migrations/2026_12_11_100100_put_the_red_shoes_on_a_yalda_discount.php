<?php

use App\Models\Branch;
use App\Models\Product;
use App\Support\Catalogue\Collections;
use App\Support\Catalogue\PriceCampaign;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;

/**
 * «کفش‌های یلدایی»: every red and crimson shoe 10% off until the end of
 * 1 Dey 1405 (2026-12-22, Tehran), then back to its own price by itself — the
 * client's choices of 2026-12-11. The same shoes are the `yalda-shoes`
 * collection; the words are that collection's own, so the page and the
 * discount cannot disagree about which shoes are «یلدایی».
 *
 * The central branch only: a franchise's prices are its own. A shoe already
 * showing a discount keeps it and gets no second cut (see PriceCampaign). A
 * deploy that lands after the campaign has ended starts nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        $ends = Carbon::create(2026, 12, 23, 0, 0, 0, 'Asia/Tehran')->utc();

        if (now()->gte($ends)) {
            return;
        }

        $central = Branch::query()->where('type', Branch::CENTRAL)->first();

        if (! $central) {
            return;
        }

        $products = Collections::narrow(
            Product::query()->where('status', 'active')->whereNotNull('published_at'),
            Collections::ALL['yalda-shoes']['words'],
        );

        $done = PriceCampaign::start('yalda-1405', 'تخفیف یلدایی', 10, $ends, $products, $central->id);

        echo "  yalda: {$done['changed']} prices lowered, {$done['skipped']} already discounted\n";
    }

    public function down(): void
    {
        // Prices put themselves back at the end of 1 Dey; nothing to undo here.
    }
};
