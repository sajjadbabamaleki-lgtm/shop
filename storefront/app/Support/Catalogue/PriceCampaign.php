<?php

namespace App\Support\Catalogue;

use App\Models\BranchOffer;
use App\Models\PriceCampaignOffer;
use App\Models\Product;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * A discount with an end date that **puts the prices back by itself**.
 *
 * The stepped sale's window only decides whether a struck-through number is
 * drawn: `hasActivePromotion()` goes false when `promotion_ends_at` passes,
 * and the lowered `price` stays exactly where it was. That is right for the
 * stepped sale, which is manual by the client's rule; it is wrong for «کفش‌های
 * یلدایی ۱۰٪ تا آخر ۱ دی» (2026-12-11), where the end of the window has to
 * mean the shoes cost what they cost before.
 *
 * `start()` lowers each offer's price by the percentage, keeps the old price
 * as the struck-through one, sets the window, and writes one
 * `price_campaign_offers` row with what was there. `end()` — run after a
 * response by EndPriceCampaignsAfterResponse, since Liara has no cron — puts
 * back every row whose window has closed, **but only where the price is still
 * the campaign's**: a price somebody changed by hand during the campaign is
 * theirs, and the row is closed without touching it.
 *
 * An offer already showing a discount is left out. Stacking a second cut on a
 * shoe already struck through would print a number nobody chose, and putting
 * it back would have to undo two campaigns in the right order.
 *
 * Every write goes through OfferPrice and the model, so `RecordsAudits` keeps
 * a row per price in both directions.
 */
final class PriceCampaign
{
    /**
     * @param  Builder<Product>  $products
     * @return array{changed: int, skipped: int}
     */
    public static function start(string $campaign, string $label, int $percent, CarbonInterface $endsAt, Builder $products, ?int $branchId = null): array
    {
        $changed = 0;
        $skipped = 0;

        $offers = BranchOffer::query()->acrossAllBranches()
            ->when($branchId, fn (Builder $q) => $q->where('branch_id', $branchId))
            ->where('status', 'active')
            ->whereHas('variant', fn (Builder $v) => $v->whereIn('product_id', $products->select('products.id')))
            ->get();

        foreach ($offers as $offer) {
            if (PriceCampaignOffer::where('campaign', $campaign)->where('branch_offer_id', $offer->id)->exists()) {
                continue;
            }

            if ($offer->hasActivePromotion()) {
                $skipped++;

                continue;
            }

            DB::transaction(function () use ($offer, $campaign, $label, $percent, $endsAt): void {
                $during = OfferPrice::scaled($offer->price, $percent, false);

                PriceCampaignOffer::create([
                    'campaign' => $campaign,
                    'label' => $label,
                    'branch_offer_id' => $offer->id,
                    'price_before' => $offer->price,
                    'compare_before' => $offer->compare_at_price,
                    'price_during' => $during,
                    'ends_at' => $endsAt,
                ]);

                OfferPrice::write($offer, $during, $offer->price);
                $offer->update(['promotion_starts_at' => now(), 'promotion_ends_at' => $endsAt]);
            });

            $changed++;
        }

        return ['changed' => $changed, 'skipped' => $skipped];
    }

    /**
     * Put back every price whose campaign has ended.
     *
     * @return int how many prices were put back
     */
    public static function end(): int
    {
        $restored = 0;

        $rows = PriceCampaignOffer::whereNull('restored_at')->where('ends_at', '<=', now())->get();

        foreach ($rows as $row) {
            DB::transaction(function () use ($row, &$restored): void {
                $offer = BranchOffer::query()->acrossAllBranches()->lockForUpdate()->find($row->branch_offer_id);

                if ($offer && $offer->price === $row->price_during) {
                    OfferPrice::write($offer, $row->price_before, $row->compare_before);
                    $offer->update(['promotion_starts_at' => null, 'promotion_ends_at' => null]);
                    $restored++;
                }

                $row->update(['restored_at' => now()]);
            });
        }

        return $restored;
    }

    /**
     * The campaign's word for this offer's discount while it runs — «تخفیف
     * یلدایی» rather than «تخفیف پله‌ای» — or null.
     */
    public static function labelFor(BranchOffer $offer): ?string
    {
        if (! $offer->hasActivePromotion()) {
            return null;
        }

        return PriceCampaignOffer::where('branch_offer_id', $offer->id)
            ->whereNull('restored_at')->where('ends_at', '>', now())
            ->value('label');
    }
}
