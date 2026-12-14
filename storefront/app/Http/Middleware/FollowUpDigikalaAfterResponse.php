<?php

namespace App\Http\Middleware;

use App\Support\Digikala\Client;
use App\Support\Digikala\FollowUp;
use App\Support\Digikala\Orders;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Asks Digikala what became of the shoes sent there and sends any price or
 * stock that moved, after a page has gone, at most every fifteen minutes —
 * the Liara app has no cron. Nothing at all without `DIGIKALA_TOKEN`, and
 * off in the suite (`DIGIKALA_SYNC=false`).
 */
class FollowUpDigikalaAfterResponse
{
    private const KEY = 'digikala:followed-up';

    private const ORDERS = 'digikala:orders-pulled';

    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if (! config('services.digikala.sync', true)) {
            return;
        }

        try {
            if (! app(Client::class)->configured()) {
                return;
            }

            // Orders every five minutes — a parcel has a promise date — and
            // the slower approval and price/stock pass every fifteen.
            if (Cache::add(self::ORDERS, true, 300)) {
                app(Orders::class)->pull();
            }
            if (Cache::add(self::KEY, true, 900)) {
                app(FollowUp::class)->run();
            }
        } catch (Throwable $e) {
            Log::error("Following up Digikala failed: {$e->getMessage()}");
        }
    }
}
