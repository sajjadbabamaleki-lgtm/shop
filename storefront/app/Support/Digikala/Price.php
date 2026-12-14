<?php

namespace App\Support\Digikala;

use App\Models\DigikalaListing;
use App\Models\DigikalaSetting;

/**
 * What a size sells for on Digikala, in Rial.
 *
 * The site's own price is never touched. Digikala's is either the shoe's own
 * figure typed in the panel (`price_override`) or the site's price plus the
 * markup, rounded **up** to the thousand Toman — up, because the markup exists
 * to cover a commission and rounding down would hand some of it back.
 */
class Price
{
    public static function for(int $siteRial, ?DigikalaListing $listing, DigikalaSetting $settings): int
    {
        if ($listing?->price_override) {
            return $listing->price_override;
        }

        $raw = $siteRial * (1 + $settings->markup_percent / 100);

        return (int) (ceil($raw / 10_000) * 10_000);
    }

    /**
     * What reaches the shop from a Digikala price once a commission of
     * `$percent` is taken — the panel's «به دست شما می‌رسد».
     */
    public static function net(int $rial, float $percent): int
    {
        return (int) round($rial * (1 - $percent / 100));
    }
}
