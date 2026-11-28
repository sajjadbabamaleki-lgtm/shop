<?php

namespace App\Support\Promo;

use App\Support\Payments\Gateway;
use App\Support\Payments\Gateways;
use Illuminate\Support\Carbon;

/**
 * ترب‌پی's Black Friday codes, and whether the shop may show them now.
 *
 * Three questions and all three must say yes: is the campaign switched on, is
 * it inside its dates in Tehran, and is ترب‌پی a gateway this shop actually
 * offers. See `config('storefront.torobpay_campaign')` for why each matters.
 */
class TorobPayCampaign
{
    public const GATEWAY = 'torobpay';

    /**
     * The codes to draw, or an empty list when nothing should be drawn.
     *
     * @return array<int, array{code: string, off_toman: ?int, min_toman: int}>
     */
    public static function codes(?Carbon $now = null): array
    {
        $config = config('storefront.torobpay_campaign');

        if (! is_array($config) || ! filter_var($config['enabled'] ?? false, FILTER_VALIDATE_BOOL)) {
            return [];
        }

        $zone = $config['timezone'] ?? 'Asia/Tehran';
        $now = ($now ?? Carbon::now())->copy()->setTimezone($zone);

        if ($now->lt(Carbon::parse($config['starts'], $zone)) || $now->gt(Carbon::parse($config['ends'], $zone))) {
            return [];
        }

        if (! self::gatewayIsOffered()) {
            return [];
        }

        return array_values($config['codes'] ?? []);
    }

    /**
     * Whole days left including today, in Tehran: ۱۰ آذر itself is 1. Read
     * by the promotional text beside the game, which says «امروز آخرین روز»
     * on the last day rather than counting down to nought.
     */
    public static function daysLeft(?Carbon $now = null): int
    {
        $zone = config('storefront.torobpay_campaign.timezone', 'Asia/Tehran');
        $today = ($now ?? Carbon::now())->copy()->setTimezone($zone)->startOfDay();
        $last = Carbon::parse(config('storefront.torobpay_campaign.ends'), $zone)->startOfDay();

        return max(0, (int) $today->diffInDays($last, false) + 1);
    }

    public static function dates(): string
    {
        return (string) config('storefront.torobpay_campaign.dates', '');
    }

    /**
     * Whether a code typed into the basket is one of ترب‌پی's, folded the way
     * people type: case and the spaces around it do not matter. Asked whether
     * or not the banner is up — a shopper who copied the code yesterday is
     * owed the same explanation today.
     */
    public static function owns(?string $typed): bool
    {
        $typed = strtoupper(trim((string) $typed));

        if ($typed === '') {
            return false;
        }

        foreach ((array) config('storefront.torobpay_campaign.codes', []) as $code) {
            if (strtoupper($code['code']) === $typed) {
                return true;
            }
        }

        return false;
    }

    private static function gatewayIsOffered(): bool
    {
        // Building the gateways can throw on a half-configured driver; a
        // banner is never worth a 500 on the home page.
        try {
            foreach (app(Gateways::class)->all() as $gateway) {
                if ($gateway instanceof Gateway && $gateway->name() === self::GATEWAY && $gateway->takesMoneyOnline()) {
                    return true;
                }
            }
        } catch (\Throwable) {
            return false;
        }

        return false;
    }
}
