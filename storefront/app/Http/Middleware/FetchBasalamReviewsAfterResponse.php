<?php

namespace App\Http\Middleware;

use App\Support\Reviews\BasalamReviews;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Copies the Basalam stall's reviews after a page has gone, once a day — the
 * Liara app has no cron (see ExpireUnpaidOrdersAfterResponse). Off in the
 * suite (BASALAM_REVIEWS=false); `php artisan basalam:reviews` does it by hand.
 */
class FetchBasalamReviewsAfterResponse
{
    private const KEY = 'basalam:reviews:fetched';

    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if (! config('storefront.basalam_reviews', true)) {
            return;
        }

        try {
            if (Cache::add(self::KEY, true, 86400)) {
                app(BasalamReviews::class)->run();
            }
        } catch (Throwable $e) {
            Log::error("Copying Basalam reviews failed: {$e->getMessage()}");
        }
    }
}
