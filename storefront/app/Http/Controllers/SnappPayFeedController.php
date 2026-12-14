<?php

namespace App\Http\Controllers;

use App\Support\SnappPay\Feed;
use App\Support\SnappPay\FeedWatch;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

/**
 * اسنپ‌پی's product feed, for their «جستجوی سرویس اعتباری» — the hand-built
 * feed of their academy page «نمایش محصولات در جستجوی اسنپ‌پی» (v1.0, read off
 * the client's own screenshots on 2026-12-14; the page refuses this container).
 *
 * Their plugin is WooCommerce-only, so a shop like this one gives them «a
 * fixed link» to a JSON file «updated daily», with these fields: `id`,
 * `title` (full: brand, model, the main words), `subtitle` (the Latin name),
 * `link`, `image_link` (an array, the main photograph first), `availability`
 * (`in stock` / `out of stock`), `regular_price` and `sale_price` **in Toman**,
 * `category` (as precise as possible), `brand`, `description` (an object of
 * attribute ⇒ value), `GTIN`, and the optional `color`, `size`,
 * `cost_shipping`, `delivery_time`. That list is the whole contract; no shape
 * around it is specified, so the answer is a plain JSON array of rows.
 *
 * GET and public, unlike ترب's POST: a fixed link is what they asked for, and
 * every figure in it is on the shop's own pages. Built once an hour per host
 * (every link is absolute) — «daily» is the floor, and an hour is what keeps a
 * crawler asking for it repeatedly from costing the live machine anything.
 *
 * Their warning applies to `id` and `link`: «از تغییر لینک محصولات خودداری
 * کنید» — the id is the product row's own, never renumbered.
 *
 * Central's catalogue, bound by hand: a machine's request, not a visitor at a
 * branch's address. Prices are stored in Rial here; `intdiv` by ten, as
 * `TorobFeedController::toman()` explains.
 */
class SnappPayFeedController extends Controller
{
    public const TTL = 3600;

    public function __invoke(): Response
    {
        $key = 'snapppay:feed:'.sha1(url('/'));

        $json = Cache::remember($key, self::TTL, function () {
            $rows = app(Feed::class)->rows();
            app(FeedWatch::class)->record($rows);

            return json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        });

        return response($json, 200, [
            'Content-Type' => 'application/json; charset=utf-8',
            'Cache-Control' => 'public, max-age='.self::TTL,
        ]);
    }
}
