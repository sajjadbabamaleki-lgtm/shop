<?php

use App\Http\Controllers\ArticleInboxController;
use App\Http\Controllers\DigikalaWebhookController;
use App\Http\Controllers\EmallsFeedController;
use App\Http\Controllers\SnappPayFeedController;
use App\Http\Controllers\TorobFeedController;
use App\Http\Middleware\VerifyTorobToken;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| ترب's product feed
|--------------------------------------------------------------------------
|
| **This file exists because the feed must not be in the `web` group**, and
| putting it there is what broke the first attempt.
|
| `web` carries `ValidateCsrfToken`. A POST from Torob's servers has no CSRF
| token and no session cookie to have got one from, so Laravel refused every
| request with **419 «صفحه منقضی شد»** before any code here ran. Torob's bot
| reported it as a failure to reach the endpoint, which is what it looked like
| from outside.
|
| **Nothing in the test suite could see it**: Laravel's own
| `ValidateCsrfToken` skips itself when it detects a test run, so all 21 cases
| passed against a middleware stack production does not have. That is why
| `TorobFeedTest` now asserts the route's middleware list directly rather than
| only exercising it — see the case there.
|
| `web` also starts a session, encrypts cookies and shares view errors, all for
| a machine that keeps none of them. A hundred pages of catalogue is a hundred
| sessions written for nothing. So the group is empty: this route gets the
| global middleware every route gets (the proxy trust, the timing header) and
| nothing else, plus its own token check.
|
| The address is unchanged — it is already with Torob — and ends in
| `/products`, which is their convention.
|
| **It answers on two paths, because Torob's bot asks for the second one.**
| The address given to them is `https://vikyplus.ir/torob_api/v3/products`, and
| both of their 404 reports name the path they actually requested:
|
|     «مسیر api/torob_api/v3/products در سرور شما یافت نشد»
|
| — an `api/` in front of it that is in neither the address they were given nor
| anything this shop wrote. Whether their crawler builds it or their panel's
| field adds it cannot be seen from here, and it does not matter: the second
| report came in at ۱۲:۵۴ on ۱۵ شهریور, half an hour *after* the endpoint was
| measured answering 401 on both hosts, so the thing being tested was never the
| address we published. Registering both is one line and ends the round trip.
| The unprefixed one stays canonical and keeps the name; nothing generates a
| link to either.
|
| POST only, and deliberately: the feed is the whole catalogue with prices, and
| a GET would put it one browser address bar away from anybody.
|
*/

Route::post('/torob_api/v3/products', TorobFeedController::class)
    ->middleware(VerifyTorobToken::class)
    ->name('torob.products');

Route::post('/api/torob_api/v3/products', TorobFeedController::class)
    ->middleware(VerifyTorobToken::class)
    ->name('torob.products.prefixed');

/*
 * ایمالز's feed, at the path their official WordPress plugin serves, so they can
 * read this shop as they read a WordPress one. Here for the same reason as
 * ترب's: a machine's POST has no CSRF token, and the `web` group would refuse
 * it with 419. See EmallsFeedController.
 */
Route::post('/wp-json/emalls_ext/v1/products', EmallsFeedController::class)
    ->name('emalls.products');

/*
 * The article inbox — see ArticleInboxController. A machine's POST again, so
 * it lives here for the same no-CSRF reason, behind its own bearer token.
 */
Route::post('/api/articles/inbox', ArticleInboxController::class)
    ->middleware('throttle:30,1')
    ->name('articles.inbox');

/*
 * اسنپ‌پی's product feed for their credit-service search — a fixed link to a
 * JSON file, which is what their academy asks of a shop their WooCommerce
 * plugin cannot serve. GET and public; see SnappPayFeedController. Here rather
 * than in `web` so a crawler's request starts no session.
 */
// Digikala's «وب‌هوک» for the shop's token: a doorbell that makes the panel
// pull its orders. No session, no CSRF — a machine posts it.
Route::match(['get', 'post'], '/webhooks/digikala', DigikalaWebhookController::class)
    ->middleware('throttle:60,1')
    ->name('digikala.webhook');

Route::get('/feeds/snapppay.json', SnappPayFeedController::class)
    ->middleware('throttle:30,1')
    ->name('snapppay.feed');
