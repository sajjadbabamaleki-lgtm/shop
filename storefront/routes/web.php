<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\ArticleController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\DiceGameController;
use App\Http\Controllers\EnquiryController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InstalmentsController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\OldAddressController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ProductCommentController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ReviewLinkController;
use App\Http\Controllers\RobotsController;
use App\Http\Controllers\ShopController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\VendorApplicationController;
use App\Http\Controllers\WishlistController;
use App\Http\Middleware\ResolveTenant;
use App\Http\Middleware\ServeStoredPageToNewVisitors;
use App\Models\Enquiry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| The storefront
|--------------------------------------------------------------------------
|
| One set of routes, registered twice: at the site root for the main store,
| and again under /{branch} for every franchise.
|
| The specification asks for subdomains — shiraz.vikyplus.ir (§11, §17). This
| deliberately does not do that, at the client's instruction: a subdomain
| means a DNS record and a TLS certificate per branch, which is a cost and an
| operation every time a franchise opens, and a path costs nothing. The domain
| mapping is kept and still resolves the main store, so §34's custom domains
| remain a row in branch_domains rather than a rewrite.
|
| The branch group is registered last on purpose. Its {branch} segment would
| otherwise swallow every fixed page, and Laravel matches in registration
| order — so /cart is the cart, and a branch could never be named "cart"
| anyway (see Branch::RESERVED_SLUGS).
|
| Both registrations share one closure, so a page added to the storefront
| exists for every branch without being written twice. That is §12: one shared
| storefront codebase, and a feature developed once available to all branches.
|
*/

$storefront = function (): void {
    Route::get('/', HomeController::class)->name('home');

    // The listing, three ways in. One controller, because a category page and
    // a search result are the same page with a different opening filter, and
    // three controllers rendering three product grids is how the three stop
    // agreeing about what "in stock" means.
    Route::get('/products', ShopController::class)->name('shop');
    Route::get('/search', ShopController::class)->name('search');
    Route::get('/categories/{category}', ShopController::class)->name('category');

    // A brand as a page of its own, because a page whose address is a query
    // string does not rank: «کفش نایک» is searched for and `?brand=nike` is
    // not an answer a search engine gives. The same listing as `?brand=`.
    Route::get('/brands/{brand}', [ShopController::class, 'brand'])->name('brand');

    // A search people type, at an address of its own — Collections.
    Route::get('/collections/{collection}', [ShopController::class, 'collection'])
        ->where('collection', '[a-z0-9-]+')
        ->name('collection');

    Route::get('/products/{product}', ProductController::class)->name('product')
        // No row carries that slug — it is very likely an address from the
        // previous website, whose slugs are different strings. See
        // OldAddressController.
        // A closure and not [Class, 'method']: Laravel calls a `missing`
        // callable statically, which fatals on an instance method.
        ->missing(fn (Request $request) => app(OldAddressController::class)->missing($request));

    /*
     * The previous website's product address: /product/<category>/<slug>,
     * singular, with the section in the path. ترب still hold about thirty-
     * eight of them and every one has been a 404 since this site went up.
     * The wildcard takes any depth, because the old scheme's middle is a
     * category path and this does not need to know its shape.
     */
    Route::get('/product/{address}', OldAddressController::class)
        ->where('address', '.*')
        ->name('product.old-address');

    /*
     * The previous website's other addresses, still in Google's index
     * (Search Console's 404 list, 2026-12-14): its blog and its shop page
     * with two of its filters. Each has a page here that means the same
     * thing, so they go there rather than 404. An old article's own slug is
     * not matched — none of those titles were carried over — so it opens the
     * article list rather than a guess.
     */
    Route::get('/blog/{any?}', fn () => redirect(storefront_route('articles'), 301))
        ->where('any', '.*');
    Route::get('/shop', fn (Request $request) => redirect(
        storefront_route('shop', array_filter([
            'sale' => $request->query('discount') === 'true' ? 1 : null,
            'sort' => $request->query('filter') === 'bestseller' ? 'bestselling' : null,
        ])),
        301,
    ));

    /*
     * The sitemap, mounted here rather than at the site root only, so every
     * franchise gets one of its own at /{branch}/sitemap.xml. That is a
     * requirement of the format and not a convenience: a sitemap may only name
     * URLs at or below its own path, so /shiraz/products/... has to be listed
     * from /shiraz/sitemap.xml. robots.txt names all of them.
     */
    Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');

    /*
     * What a buyer thought of the shoe — «فقط کسی که خریده».
     *
     * `auth:customer` says somebody is signed in; the controller's `boughtIt()`
     * says this account has owned this shoe, and it is the second that the
     * client asked for. Both, because neither implies the other.
     *
     * Named `product.comment` and *not* `account.*`, unlike the wishlist and
     * the messages above: this address is a product's, and calling it an
     * account route to win a redirect would be a lie in the one place a
     * reader looks up what a URL is. The redirect is handled where it belongs
     * instead — `redirectGuestsTo` in `bootstrap/app.php` names this route
     * beside its `*account*` rule, so a signed-out shopper still lands on the
     * shopper's sign-in and not the staff one.
     *
     * Throttled: it is a form that writes a row, like the enquiries below.
     * Generously, because an edit is a second post and somebody rewriting a
     * sentence they are not happy with must not be locked out of their own
     * comment.
     */
    Route::post('/products/{product}/comments', [ProductCommentController::class, 'store'])
        ->middleware(['auth:customer', 'throttle:20,60'])
        ->name('product.comment');

    // The basket. Everything that changes it is a POST, so a refresh cannot
    // add a second pair of shoes.
    Route::get('/cart', [CartController::class, 'show'])->name('cart');
    Route::post('/cart', [CartController::class, 'add'])->name('cart.add');
    Route::post('/cart/update', [CartController::class, 'update'])->name('cart.update');
    Route::post('/cart/remove', [CartController::class, 'remove'])->name('cart.remove');
    Route::post('/cart/discount', [CartController::class, 'discount'])->name('cart.discount');

    Route::get('/checkout', [CheckoutController::class, 'show'])->name('checkout');
    Route::post('/checkout', [CheckoutController::class, 'store'])->name('checkout.place');

    // Tracking is registered before the order page so that /orders is the
    // lookup form and /orders/VP-XXXX is one order — the fixed path has to
    // win, and Laravel matches in registration order.
    // «فروشنده شوید». Public, rate-limited, and it creates a pending vendor
    // and nothing else — §4's approval is not weakened by letting people
    // apply without being phoned first.
    Route::get('/vendors/apply', [VendorApplicationController::class, 'show'])->name('vendors.apply');
    Route::post('/vendors/apply', [VendorApplicationController::class, 'store'])
        ->middleware('throttle:6,60')
        ->name('vendors.apply.store');

    /*
     * A shopper's own account. The `customer` guard, never `web` — a shopper's
     * session must not satisfy a staff authorization check (§21).
     *
     * Registered inside the branch group like everything else, so a franchise's
     * customer signs in on that franchise's site. The identity behind it is one
     * identity across all of them; what is per-branch is which orders the
     * account page can show.
     *
     * Both forms are throttled. They take a phone number and say whether it
     * signs in, which is exactly the shape of thing that gets walked through a
     * list of numbers if nothing stops it.
     */
    Route::get('/account/enter', [AccountController::class, 'show'])->name('account.enter');

    /*
     * The number first, then either a password or a code. Every one of these is
     * throttled, and not all with the same number — they are different risks.
     *
     * Sending a code is the expensive one: every request is an SMS somebody
     * pays for, and a script pointed at it is both a bill and a way to flood
     * one person's phone. `LoginCode::nextSendAllowedAt` already holds each
     * number to one code every 90 seconds; this holds each *browser* to ten an
     * hour, for the case where the numbers are all different. `start` sends one
     * too, for a number with no password, so it carries the same limit.
     *
     * Verifying and the password are throttled against guessing. The password
     * has no minimum length by explicit instruction, so this limit is not a
     * belt beside a brace — it is most of what stands there.
     */
    Route::post('/account/start', [AccountController::class, 'start'])
        ->middleware('throttle:10,60')->name('account.start');
    Route::post('/account/code', [AccountController::class, 'code'])
        ->middleware('throttle:10,60')->name('account.code');
    Route::post('/account/password', [AccountController::class, 'password'])
        ->middleware('throttle:20,10')->name('account.password');
    Route::post('/account/verify', [AccountController::class, 'verify'])
        ->middleware('throttle:20,10')->name('account.verify');
    Route::post('/account/restart', [AccountController::class, 'restart'])->name('account.restart');

    Route::post('/account/logout', [AccountController::class, 'logout'])->name('account.logout');
    Route::get('/account', [AccountController::class, 'index'])
        ->middleware('auth:customer')->name('account');
    Route::post('/account/password/change', [AccountController::class, 'changePassword'])
        ->middleware('auth:customer')->name('account.password.change');

    /*
     * The name on the account, and nothing else. The number is deliberately
     * not editable here — see `updateProfile`: it is the credential, and a
     * form that could change it would be a takeover with no code involved.
     */
    Route::post('/account/profile', [AccountController::class, 'updateProfile'])
        ->middleware('auth:customer')->name('account.profile');

    /*
     * The content pages. Fixed paths, one controller, no parameters — the
     * segment is a route default rather than something a visitor supplies, so
     * /about is the only way to reach the about page and there is no
     * /pages/{anything} to walk.
     *
     * Registered before the tracking routes for no reason other than reading
     * order; none of these paths can collide with a branch, because every one
     * of them is in Branch::RESERVED_SLUGS.
     */
    foreach (PageController::PAGES as $path => $name) {
        Route::get("/{$path}", PageController::class)->defaults('page', $path)->name($name);
    }

    /*
     * «مقالات» — the shop's own writing, which it had nowhere for.
     *
     * Two pages and no form. Not branch-scoped: an article is the shop's and
     * reads the same at every counter, so a franchise's visitor gets the same
     * list. `articles` is in `Branch::RESERVED_SLUGS`, so no branch can ever
     * be opened at an address that would swallow it.
     */
    Route::get('/articles', [ArticleController::class, 'index'])->name('articles');
    Route::get('/articles/{article}', [ArticleController::class, 'show'])->name('article');

    /*
     * A reader's comment under an article.
     *
     * `auth:customer` and nothing more: a shoe's comment is open to «فقط کسی که
     * خریده», and that purchase is what makes it worth reading — an article has
     * no purchase behind it, so the same rule would close the box to everybody.
     *
     * Named `article.comment` and listed in `redirectGuestsTo` beside
     * `product.comment`, for the reason written there: the address is an
     * article's, and renaming it `account.*` to win a redirect would misname a
     * URL in the one file a reader looks it up in.
     */
    Route::post('/articles/{article}/comments', [ArticleController::class, 'comment'])
        ->middleware(['auth:customer', 'throttle:20,60'])
        ->name('article.comment');

    /*
     * «فروش عمده» and «اخذ نمایندگی». A page and a form each, one controller,
     * the kind fixed by the route rather than posted — a `kind` that arrived
     * in the request body is a franchise application filed as a wholesale
     * enquiry by anybody who edits a hidden field.
     *
     * Both throttled: they are public forms that write a row.
     */
    foreach (Enquiry::kinds() as $kind => $label) {
        Route::get("/{$kind}", [EnquiryController::class, 'show'])
            ->defaults('kind', $kind)->name($kind);

        Route::post("/{$kind}/enquiry", [EnquiryController::class, 'store'])
            ->defaults('kind', $kind)
            ->middleware('throttle:6,60')
            ->name("{$kind}.send");
    }

    /*
     * «لیست علاقمندی». Saved on the account, so it survives a new phone.
     *
     * Named `account.wishlist*` and not `wishlist*`, and that is not a
     * tidiness: `redirectGuestsTo` above decides which of the two sign-ins a
     * guest is sent to by matching `*account*` on the route name, so a shopper
     * who taps the heart without being signed in lands on the shopper's form.
     * Renaming these drops them into the staff sign-in, which is a dead end
     * their account cannot satisfy.
     *
     * `auth:customer` explicitly, never the bare `auth` — §21.
     */
    Route::middleware('auth:customer')->group(function (): void {
        Route::get('/account/wishlist', [WishlistController::class, 'index'])->name('account.wishlist');
        Route::post('/account/wishlist', [WishlistController::class, 'store'])->name('account.wishlist.add');
        Route::post('/account/wishlist/remove', [WishlistController::class, 'destroy'])->name('account.wishlist.remove');
    });

    /*
     * §11's messages, the customer's side.
     *
     * Behind `auth:customer` and named `account.*` — both deliberate. The
     * guard, because a thread is a history with photographs in it and the
     * order page's «number plus telephone» is not a standard to open that at;
     * the name, because `redirectGuestsTo` picks between the two sign-ins by
     * matching `*account*`, so a shopper who taps «پیام‌های من» lands on the
     * shopper's form and not the staff one.
     */
    Route::middleware('auth:customer')->group(function (): void {
        Route::get('/account/messages', [MessageController::class, 'index'])->name('account.messages');
        Route::post('/account/messages', [MessageController::class, 'store'])
            ->middleware('throttle:20,60')->name('account.messages.store');
        Route::get('/account/messages/{conversation}', [MessageController::class, 'show'])->name('account.message');
        Route::post('/account/messages/{conversation}', [MessageController::class, 'reply'])
            ->middleware('throttle:40,60')->name('account.message.reply');
        Route::get('/account/messages/{conversation}/files/{attachment}', [MessageController::class, 'file'])
            ->name('account.message.file');
    });

    /*
     * §6's card payment.
     *
     * The callback carries no authentication and that is deliberate:
     * the customer coming back from a gateway may have lost their session on
     * the way — a gateway can return in a new tab, and a phone can drop a
     * cookie — and refusing them there would mean money taken with the order
     * left unpaid. What stands in its place is the authority, which ZarinPal
     * chose and nobody can guess, and the server-to-server verify behind it.
     *
     * Declared inside the storefront group so the callback URL carries the
     * branch prefix: a franchise's customer must come back to the franchise's
     * own address, or the order page they land on is the wrong shop's.
     */
    /*
     * Asked by the order page once it is on screen, never during its render:
     * اسنپ‌پی's `eligible` is a round trip to Tehran and the page is already
     * the slowest thing this shop serves. See InstalmentsController.
     */
    Route::get('/orders/{order}/instalments/{gateway?}', [InstalmentsController::class, 'show'])
        ->middleware('throttle:60,1')->name('order.instalments');

    Route::post('/orders/{order}/pay/{gateway?}', [PaymentController::class, 'pay'])
        ->where('gateway', '[a-z-]+')
        ->middleware('throttle:20,10')->name('order.pay');

    /*
     * **The empty case is the one that must not move**: `/checkout/callback`
     * with nothing after it is the address زرین‌پال was given, and a payment
     * opened an hour before a deploy comes home to it. Naming a gateway picks
     * the driver.
     *
     * **Two methods, because the two providers return differently.** زرین‌پال
     * sends the customer back with a GET and its authority in the query
     * string; اسنپ‌پی **POSTs a form** — «نتیجه تراکنش کاربر به صورت POST یک
     * فرم … به آن آدرس ارسال گردد» — carrying `transactionId`, `state` and
     * `amount`. One address, one handler, and the driver reads whichever of
     * the two its own return carries. The POST is excused CSRF in
     * `bootstrap/app.php`, for the same reason ترب's feed is: the form comes
     * from somebody else's server and has no token of ours to carry.
     */
    Route::get('/checkout/callback/{gateway?}', [PaymentController::class, 'callback'])
        ->where('gateway', '[a-z-]+')
        ->name('payment.callback');

    Route::post('/checkout/callback/{gateway}', [PaymentController::class, 'callback'])
        ->where('gateway', '[a-z-]+')
        ->name('payment.callback.post');

    /*
     * «تاس شانس». One throw per visitor, decided on this side — see
     * App\Support\Game\DiceGame for why the browser is told the result
     * rather than asked for it.
     *
     * Throttled because it writes a row and can mint a discount code; the
     * unique index is what actually stops a second throw, and this stops
     * somebody hammering it from making the database work for nothing.
     */
    Route::post('/game/dice', [DiceGameController::class, 'roll'])
        ->middleware('throttle:20,1')->name('game.dice');

    Route::get('/orders', [OrderController::class, 'track'])->name('orders.track');
    Route::get('/orders/{order}', [OrderController::class, 'show'])->name('order');
    Route::post('/orders/{order}/cancel', [OrderController::class, 'cancel'])->name('order.cancel');
};

/*
 * The panel goes on before the storefront, because the storefront's branch
 * group is a bare {branch} segment that would otherwise swallow /admin — and
 * Laravel matches in registration order. ("admin" is also in
 * Branch::RESERVED_SLUGS, so no franchise can ever be named it.)
 */
Route::prefix('admin')->name('admin.')->group(base_path('routes/admin.php'));
Route::prefix('vendor')->name('vendor.')->group(base_path('routes/vendor.php'));

/*
 * robots.txt, and the host root is the only place it is ever read from — so it
 * is registered once here and not inside the storefront closure, which would
 * also mount a /{branch}/robots.txt that no crawler would ever ask for.
 *
 * It must be registered before the {branch} group below, which is a bare
 * {branch} segment that would otherwise match "robots.txt" as a branch name.
 * No ResolveTenant: the file is about the whole host, and it names every
 * branch's sitemap rather than belonging to one of them.
 */
Route::get('/robots.txt', RobotsController::class)->name('robots');

// The short link in the «what did you think?» text (AskForReviews). Before the
// {branch} group for the same reason as robots.txt.
Route::get('/r/{code}', ReviewLinkController::class)->name('review.link');

Route::middleware([ResolveTenant::class, ServeStoredPageToNewVisitors::class])->group($storefront);

Route::prefix('{branch}')
    ->middleware([ResolveTenant::class, ServeStoredPageToNewVisitors::class])
    ->name('branch.')
    ->group($storefront);
