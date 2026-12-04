<?php

namespace App\Http\Middleware;

use App\Support\Reviews\AskForReviews;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Runs AskForReviews after a page has gone, at most every ten minutes — the
 * Liara app has no cron, the same reason ExpireUnpaidOrdersAfterResponse
 * exists. Off in the suite (ASK_FOR_REVIEWS=false).
 */
class AskForReviewsAfterResponse
{
    private const KEY = 'reviews:asked';

    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if (! config('storefront.ask_for_reviews', true)) {
            return;
        }

        try {
            if (Cache::add(self::KEY, true, 600)) {
                app(AskForReviews::class)->run();
            }
        } catch (Throwable $e) {
            Log::error("Asking for reviews failed: {$e->getMessage()}");
        }
    }
}
