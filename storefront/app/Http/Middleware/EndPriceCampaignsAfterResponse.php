<?php

namespace App\Http\Middleware;

use App\Support\Catalogue\PriceCampaign;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Puts a dated campaign's prices back once it has ended, after a page has
 * gone, at most once a minute — the Liara app has no cron, the same reason
 * ExpireUnpaidOrdersAfterResponse exists. Off in the suite
 * (END_PRICE_CAMPAIGNS=false).
 */
class EndPriceCampaignsAfterResponse
{
    private const KEY = 'price-campaigns:ended';

    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if (! config('storefront.end_price_campaigns', true)) {
            return;
        }

        try {
            if (Cache::add(self::KEY, true, 60)) {
                PriceCampaign::end();
            }
        } catch (Throwable $e) {
            Log::error("Ending price campaigns failed: {$e->getMessage()}");
        }
    }
}
