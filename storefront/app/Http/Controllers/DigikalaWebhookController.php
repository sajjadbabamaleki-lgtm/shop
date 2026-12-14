<?php

namespace App\Http\Controllers;

use App\Support\Digikala\Client;
use App\Support\Digikala\Orders;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * The address given to Digikala as the token's «وب‌هوک» — their page will not
 * finish activating a token without one.
 *
 * What arrives is treated as a doorbell, never as data: it may be locked to
 * this shop's key, its shape is not documented beyond the event types, and
 * anyone can post here. So the body is not trusted or stored; a ring makes
 * the panel pull ship-by-seller orders from Digikala itself — the same pull
 * that runs every five minutes anyway — at most once a minute, after the
 * answer has gone. Digikala gets its 200 at once.
 */
class DigikalaWebhookController extends Controller
{
    public const COOLDOWN = 'digikala:webhook-pull';

    public function __invoke(Request $request): JsonResponse
    {
        if ($request->isMethod('post') && app(Client::class)->configured() && Cache::add(self::COOLDOWN, true, 60)) {
            dispatch(function (): void {
                try {
                    app(Orders::class)->pull();
                } catch (\Throwable $e) {
                    Log::warning('Digikala webhook pull failed: '.$e->getMessage());
                }
            })->afterResponse();
        }

        return response()->json(['status' => 'ok']);
    }
}
