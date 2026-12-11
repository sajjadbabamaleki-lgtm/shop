<?php

namespace App\Support\Promo;

use App\Http\Controllers\ShopController;
use App\Models\PriceCampaignOffer;
use App\Models\Product;
use App\Support\Catalogue\Collections;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * «کفش‌های یلدایی» on the home page (2026-12-11): a tile at the head of the
 * category row and a band of the shoes under it — «کسی که میاد تو بفهمه».
 *
 * **Drawn only while the Yalda campaign is running**: a price of it not yet
 * put back and its window still open. The moment `PriceCampaign::end()` runs,
 * or the window passes, this answers null and both disappear without a
 * deploy. It is also why `check-parity.js` cannot see either: no campaign
 * exists where the preview is drawn.
 */
final class YaldaBand
{
    public const CAMPAIGN = 'yalda-1405';

    public const COLLECTION = 'yalda-shoes';

    /**
     * @return array{products: Collection<int, Product>, count: int, photo: ?string, ends: string}|null
     */
    public static function data(): ?array
    {
        $running = PriceCampaignOffer::where('campaign', self::CAMPAIGN)
            ->whereNull('restored_at')
            ->where('ends_at', '>', now())
            ->exists();

        if (! $running) {
            return null;
        }

        $words = Collections::ALL[self::COLLECTION]['words'];

        $count = ShopController::shelfOf($words)->count();

        if ($count === 0) {
            return null;
        }

        $products = ShopController::shelfOf($words)
            ->whereHas('variants', fn (Builder $v) => $v->sellable())
            ->whereHas('media')
            ->limit(8)
            ->get();

        if ($products->isEmpty()) {
            return null;
        }

        return [
            'products' => $products,
            'count' => $count,
            'photo' => $products->first()->imagePath(),
            'ends' => 'تا پایان ۱ دی',
        ];
    }
}
