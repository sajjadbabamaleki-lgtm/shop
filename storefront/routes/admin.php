<?php

use App\Http\Controllers\Admin\ArticleController;
use App\Http\Controllers\Admin\CatalogueController;
use App\Http\Controllers\Admin\CommentController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DigikalaController;
use App\Http\Controllers\Admin\DigikalaDeskController;
use App\Http\Controllers\Admin\DiscountController;
use App\Http\Controllers\Admin\EnquiryController;
use App\Http\Controllers\Admin\FrontPageController;
use App\Http\Controllers\Admin\FulfilmentController;
use App\Http\Controllers\Admin\FulfilmentSettingsController;
use App\Http\Controllers\Admin\FunnelController;
use App\Http\Controllers\Admin\GatewayCheckController;
use App\Http\Controllers\Admin\InboxController;
use App\Http\Controllers\Admin\InventoryController;
use App\Http\Controllers\Admin\MarketplaceController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\PricingController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\ReturnsController;
use App\Http\Controllers\Admin\SearchController;
use App\Http\Controllers\Admin\SeoController;
use App\Http\Controllers\Admin\SessionController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\SnappPayFeedController;
use App\Http\Controllers\Admin\StaffController;
use App\Http\Controllers\Admin\StaffPasswordController;
use App\Http\Middleware\RequirePermission;
use App\Http\Middleware\RequirePlatformPermission;
use App\Http\Middleware\ResolveAdminTenant;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| The branch panel
|--------------------------------------------------------------------------
|
| §19's franchise panel. Hand-built in the storefront's own materials rather
| than on an admin framework — the client's decision, recorded in
| IMPLEMENTATION-PLAN.md, and the reason these views look like the shop.
|
| Deliberately outside the storefront's route groups. Those resolve the branch
| from the address, which is right for a customer choosing a shop to browse and
| catastrophic for an administrator choosing whose data to edit. Here
| ResolveAdminTenant resolves it from the signed-in user instead (§18).
|
| Every route that changes something names the permission it needs. Reading a
| page and editing what is on it are different permissions on purpose: branch
| staff may see the price list, only a manager may change it.
|
*/

/*
 * `auth:web` and `guest:web` throughout, never the bare form.
 *
 * The bare one means "the default guard", and the default is a runtime value —
 * a config change, or anything that calls `shouldUse()`, moves it. Now that
 * shoppers have a guard of their own, "whichever guard is currently default" is
 * the last thing this stack should be asking: a customer session must never be
 * able to satisfy the panel's authentication, and naming the guard is what
 * makes that true by construction rather than by what config happens to say.
 */
Route::middleware('guest:web')->group(function (): void {
    Route::get('/login', [SessionController::class, 'show'])->name('login');
    Route::post('/login', [SessionController::class, 'store'])->name('login.store');
});

Route::post('/logout', [SessionController::class, 'destroy'])->middleware('auth:web')->name('logout');

Route::middleware(['auth:web', ResolveAdminTenant::class])->group(function (): void {
    Route::get('/', DashboardController::class)->name('dashboard');

    Route::post('/branch', [SettingsController::class, 'switchBranch'])->name('branch.switch');

    /*
     * §14's global search. Inside the branch group because most of what it
     * finds is a branch's — an order, a customer, a code — and the tenant has
     * to be resolved before any of those can be read. No permission of its
     * own: it searches only what the person could already open, and the
     * controller drops each group they may not.
     */
    Route::get('/search', SearchController::class)->name('search');

    Route::get('/orders', [OrderController::class, 'index'])->name('orders');

    // Both of these are declared **before** `/orders/{order}`, or the bare
    // segment swallows them: «export» and «bulk» are perfectly good order keys
    // as far as a route parameter is concerned, and the model binding would
    // 404 on them with nothing to say why. Laravel matches in registration
    // order, so the specific ones come first — the same reason `/admin` itself
    // is registered before the storefront's `{branch}` group.
    Route::get('/orders/export', [OrderController::class, 'export'])->name('orders.export');
    // «تعیین وضعیت سفارش‌ها»: every order of the last day, two days or week,
    // grouped by day, on one printable sheet. Before `/orders/{order}` for
    // the same reason as the two beside it.
    Route::get('/orders/status-sheet', [OrderController::class, 'sheet'])->name('orders.sheet');
    Route::post('/orders/bulk', [OrderController::class, 'bulk'])
        ->middleware(RequirePermission::class.':branch.orders.manage')
        ->name('orders.bulk');

    Route::get('/orders/{order}', [OrderController::class, 'show'])->name('order');
    /*
     * The two sheets of paper an order produces: the label that goes on the
     * parcel — «یک طرف ادرس خودمون باشه، یک طرفم ادرس مشتری» — and the
     * invoice the shop keeps. Read-only, so no permission beyond seeing the
     * order, which is the same as the screen they are printed from.
     */
    Route::get('/orders/{order}/label', [OrderController::class, 'label'])->name('order.label');
    // The label page tells the server when it was really printed (the
    // browser's `afterprint`), so a second print can be warned about.
    Route::post('/orders/{order}/label/printed', [OrderController::class, 'labelPrinted'])->name('order.label.printed');
    Route::get('/orders/{order}/invoice', [OrderController::class, 'invoice'])->name('order.invoice');
    Route::post('/orders/{order}/plan', [OrderController::class, 'plan'])
        ->middleware(RequirePermission::class.':branch.orders.manage')
        ->name('order.plan');
    Route::post('/orders/{order}', [OrderController::class, 'update'])
        ->middleware(RequirePermission::class.':branch.orders.manage')
        ->name('order.update');
    /*
     * «مرجوعی» — part of an اسنپ‌پی order coming back, and the whole of one
     * going back. Both under the same permission as any other change to an
     * order, and both irreversible on the provider's side, which is why the
     * screen asks before it posts. See ReturnsController.
     */
    Route::post('/orders/{order}/return', [ReturnsController::class, 'store'])
        ->middleware(RequirePermission::class.':branch.orders.manage')
        ->name('order.return');
    Route::post('/orders/{order}/instalments/cancel', [ReturnsController::class, 'cancel'])
        ->middleware(RequirePermission::class.':branch.orders.manage')
        ->name('order.instalments.cancel');

    Route::post('/orders/{order}/note', [OrderController::class, 'annotate'])
        ->middleware(RequirePermission::class.':branch.orders.manage')
        ->name('order.annotate');

    // «سفارش تستی»: leaves the order out of the dashboard and the reports.
    Route::post('/orders/{order}/test', [OrderController::class, 'markTest'])
        ->middleware(RequirePermission::class.':branch.orders.manage')
        ->name('order.test');

    // §7's primary actions. Separate routes rather than one «update» with a
    // mode, because each writes different things and each has its own rules:
    // confirming starts the clock, shipping records an event, delaying moves a
    // promise. One endpoint switching on a hidden field is how a delay ends up
    // able to mark something delivered.
    Route::post('/orders/{order}/confirm', [FulfilmentController::class, 'confirm'])
        ->middleware(RequirePermission::class.':branch.orders.manage')
        ->name('order.confirm');
    Route::post('/orders/{order}/ship', [FulfilmentController::class, 'ship'])
        ->middleware(RequirePermission::class.':branch.orders.manage')
        ->name('order.ship');
    Route::post('/orders/{order}/delay', [FulfilmentController::class, 'delay'])
        ->middleware(RequirePermission::class.':branch.orders.manage')
        ->name('order.delay');

    // The rest of the lifecycle, in the same shape and for the same reason.
    //
    // The order page used to end in a row of bare status buttons under the
    // sentence «از «ثبت شد» می‌توان رفت به:», which describes the state machine
    // rather than the shop's work — and «پرداخت شد» flipped a column without
    // recording when the money came, how, or against what. «لغو شد» threw away
    // the reason even though `SettleOrder::cancelled` has always taken one.
    //
    // So: taking payment writes a payment, cancelling writes a reason, and
    // delivery records the hour it arrived. `order.update` stays — the bulk bar
    // moves many orders at once and needs a plain transition — but nothing on
    // the page posts to it any more.
    Route::post('/orders/{order}/pay', [OrderController::class, 'pay'])
        ->middleware(RequirePermission::class.':branch.orders.manage')
        ->name('order.pay');
    Route::post('/orders/{order}/cancel', [OrderController::class, 'cancel'])
        ->middleware(RequirePermission::class.':branch.orders.manage')
        ->name('order.cancel');
    Route::post('/orders/{order}/deliver', [OrderController::class, 'deliver'])
        ->middleware(RequirePermission::class.':branch.orders.manage')
        ->name('order.deliver');

    /*
     * §11's inbox, the shop's side.
     *
     * `branch.orders.manage`, reused rather than invented. A new permission
     * would be a row in `RolesAndPermissionsSeeder`, and the seeder only runs
     * on an empty catalogue — production has not been empty for weeks, so the
     * permission would not exist there and this screen would be unreachable on
     * the live site while passing every test. See CLAUDE.md on seeders.
     *
     * The audience is right anyway: whoever answers about an order is whoever
     * handles orders.
     */
    Route::get('/inbox', [InboxController::class, 'index'])
        ->middleware(RequirePermission::class.':branch.orders.manage')
        ->name('inbox');
    Route::get('/inbox/{conversation}', [InboxController::class, 'show'])
        ->middleware(RequirePermission::class.':branch.orders.manage')
        ->name('conversation');
    Route::post('/inbox/{conversation}', [InboxController::class, 'reply'])
        ->middleware(RequirePermission::class.':branch.orders.manage')
        ->name('conversation.reply');
    Route::post('/inbox/{conversation}/status', [InboxController::class, 'status'])
        ->middleware(RequirePermission::class.':branch.orders.manage')
        ->name('conversation.status');
    Route::get('/inbox/{conversation}/files/{attachment}', [InboxController::class, 'file'])
        ->middleware(RequirePermission::class.':branch.orders.manage')
        ->name('conversation.file');

    Route::get('/inventory', [InventoryController::class, 'index'])->name('inventory');
    Route::post('/inventory', [InventoryController::class, 'update'])
        ->middleware(RequirePermission::class.':branch.inventory.manage')
        ->name('inventory.update');
    Route::post('/inventory/bulk', [InventoryController::class, 'bulk'])
        ->middleware(RequirePermission::class.':branch.inventory.manage')
        ->name('inventory.bulk');

    Route::get('/pricing', [PricingController::class, 'index'])
        ->middleware(RequirePermission::class.':branch.pricing.manage')
        ->name('pricing');
    Route::post('/pricing', [PricingController::class, 'update'])
        ->middleware(RequirePermission::class.':branch.pricing.manage')
        ->name('pricing.update');
    /*
     * Every price the filter is showing, moved by a percentage.
     *
     * «نباید دونه دونه همه رنگاشو برم جدا جدا قیمتشونو ببرم بالا» — a shoe
     * arrives here one colourway per product with a row per size, so putting
     * one make up twenty percent was thirty forms. Same permission as the
     * single-price form beside it: it is the same act, done to more rows.
     */
    Route::post('/pricing/bulk', [PricingController::class, 'bulk'])
        ->middleware(RequirePermission::class.':branch.pricing.manage')
        ->name('pricing.bulk');

    // A discount is pricing, so it needs the pricing permission.
    Route::get('/discounts', [DiscountController::class, 'index'])
        ->middleware(RequirePermission::class.':branch.pricing.manage')
        ->name('discounts');
    Route::post('/discounts', [DiscountController::class, 'store'])
        ->middleware(RequirePermission::class.':branch.pricing.manage')
        ->name('discounts.store');
    Route::post('/discounts/{code}/toggle', [DiscountController::class, 'toggle'])
        ->middleware(RequirePermission::class.':branch.pricing.manage')
        ->name('discounts.toggle');

    /*
     * The catalogue is not a branch's: a product, its sizes and its
     * photographs are the same everywhere, and it is the price and the stock
     * that belong to a shop. So it needs `catalogue.manage`, and a franchise
     * manager cannot rename the brand's products for everybody.
     *
     * Adding a size is the one place the two meet — it opens that size for
     * sale at the branch the person is standing in.
     */
    // «سئو برندها و دسته‌ها»: the words a search engine shows for a brand page
    // and a section page. The platform's, like the catalogue.
    Route::get('/seo', [SeoController::class, 'index'])
        ->middleware(RequirePlatformPermission::class.':catalogue.manage')
        ->name('seo');
    Route::post('/seo/brands/{brand}', [SeoController::class, 'brand'])
        ->middleware(RequirePlatformPermission::class.':catalogue.manage')
        ->name('seo.brand');
    Route::post('/seo/categories/{category}', [SeoController::class, 'category'])
        ->middleware(RequirePlatformPermission::class.':catalogue.manage')
        ->name('seo.category');

    // «لیست اسنپ‌پی»: what اسنپ‌پی's search reads, and the name and address
    // changes their support has to be told about. Central's catalogue.
    Route::middleware(RequirePlatformPermission::class.':catalogue.manage')->group(function (): void {
        Route::get('/snapppay-feed', [SnappPayFeedController::class, 'index'])->name('snapppay-feed');
        Route::post('/snapppay-feed/told', [SnappPayFeedController::class, 'acknowledge'])->name('snapppay-feed.told');
    });

    // «دیجی‌کالا»: this shop's shoes on its Digikala seller account. The
    // platform's, like the catalogue — Digikala sells from central's shelf.
    Route::middleware(RequirePlatformPermission::class.':catalogue.manage')->prefix('digikala')->name('digikala')->group(function (): void {
        Route::get('/', [DigikalaController::class, 'index']);
        Route::post('/settings', [DigikalaController::class, 'settings'])->name('.settings');
        Route::post('/key', [DigikalaController::class, 'makeKey'])->name('.key');
        Route::post('/token', [DigikalaController::class, 'token'])->name('.token');
        Route::get('/categories/{category}', [DigikalaController::class, 'category'])->name('.category');
        Route::post('/categories/{category}', [DigikalaController::class, 'chooseCategory'])->name('.category.choose');
        Route::post('/categories/{category}/details', [DigikalaController::class, 'categoryDetails'])->name('.category.details');
        Route::get('/brands/{brand}', [DigikalaController::class, 'brand'])->name('.brand');
        Route::post('/brands/{brand}', [DigikalaController::class, 'chooseBrand'])->name('.brand.choose');
        Route::post('/brands/{brand}/forget', [DigikalaController::class, 'forgetBrand'])->name('.brand.forget');
        Route::post('/products/{product}/price', [DigikalaController::class, 'price'])->name('.price');
        Route::get('/products/{product}', [DigikalaController::class, 'product'])->name('.product');
        Route::post('/products/{product}', [DigikalaController::class, 'productAnswers'])->name('.product.answers');
        Route::post('/send', [DigikalaController::class, 'send'])->name('.send');
        Route::post('/follow-up', [DigikalaController::class, 'followUp'])->name('.follow-up');

        Route::get('/orders', [DigikalaDeskController::class, 'orders'])->name('.orders');
        Route::post('/orders/pull', [DigikalaDeskController::class, 'pull'])->name('.orders.pull');
        Route::post('/orders/{order}/advance', [DigikalaDeskController::class, 'advance'])->name('.orders.advance');
        Route::post('/orders/{order}/tracking', [DigikalaDeskController::class, 'track'])->name('.orders.track');
        Route::post('/orders/{order}/items/{item}/cancel', [DigikalaDeskController::class, 'cancel'])->name('.orders.cancel');
        Route::get('/questions', [DigikalaDeskController::class, 'questions'])->name('.questions');
        Route::post('/questions/answer', [DigikalaDeskController::class, 'answer'])->name('.questions.answer');
        Route::get('/tickets', [DigikalaDeskController::class, 'tickets'])->name('.tickets');
        Route::get('/tickets/{ticket}', [DigikalaDeskController::class, 'ticket'])->whereNumber('ticket')->name('.ticket');
        Route::post('/tickets/{ticket}', [DigikalaDeskController::class, 'reply'])->whereNumber('ticket')->name('.ticket.reply');
    });

    Route::get('/catalogue', [CatalogueController::class, 'index'])
        ->middleware(RequirePlatformPermission::class.':catalogue.manage')
        ->name('catalogue');
    Route::get('/catalogue/new', [CatalogueController::class, 'create'])
        ->middleware(RequirePlatformPermission::class.':catalogue.manage')
        ->name('product.create');
    Route::post('/catalogue', [CatalogueController::class, 'store'])
        ->middleware(RequirePlatformPermission::class.':catalogue.manage')
        ->name('product.store');
    // Many products at once: into a section, onto the stepped sale, or out of
    // stock here. Before `/catalogue/{product}`, whose POST would otherwise
    // read «bulk» as a product's slug and 404.
    Route::post('/catalogue/bulk', [CatalogueController::class, 'bulk'])
        ->middleware(RequirePlatformPermission::class.':catalogue.manage')
        ->name('catalogue.bulk');
    Route::get('/catalogue/{product}', [CatalogueController::class, 'edit'])
        ->middleware(RequirePlatformPermission::class.':catalogue.manage')
        ->name('product.edit');
    Route::post('/catalogue/{product}', [CatalogueController::class, 'update'])
        ->middleware(RequirePlatformPermission::class.':catalogue.manage')
        ->name('product.update');
    Route::post('/catalogue/{product}/variants', [CatalogueController::class, 'storeVariant'])
        ->middleware(RequirePlatformPermission::class.':catalogue.manage')
        ->name('product.variants.store');
    Route::post('/catalogue/{product}/variants/{variant}', [CatalogueController::class, 'retireVariant'])
        ->middleware(RequirePlatformPermission::class.':catalogue.manage')
        ->name('product.variants.retire');
    /*
     * The price of one size, from the shoe's own screen.
     *
     * `/admin/pricing` could always do this and still can; what it could not do
     * was be found by somebody standing on the product they wanted to reprice —
     * «چرا نمیشه از پنل ادمین قیمت های قبلیرو ادیت کرد». Same permission as
     * everything else on this screen: repricing is managing the catalogue.
     */
    Route::post('/catalogue/{product}/variants/{variant}/price', [CatalogueController::class, 'updateVariantPrice'])
        ->middleware(RequirePlatformPermission::class.':catalogue.manage')
        ->name('product.variants.price');
    Route::post('/catalogue/{product}/media', [CatalogueController::class, 'storeMedia'])
        ->middleware(RequirePlatformPermission::class.':catalogue.manage')
        ->name('product.media.store');
    // The whole grid's order, from a drag or from one arrow. See orderMedia.
    Route::post('/catalogue/{product}/media/order', [CatalogueController::class, 'orderMedia'])
        ->middleware(RequirePlatformPermission::class.':catalogue.manage')
        ->name('product.media.order');
    Route::post('/catalogue/{product}/media/{media}/primary', [CatalogueController::class, 'primaryMedia'])
        ->middleware(RequirePlatformPermission::class.':catalogue.manage')
        ->name('product.media.primary');
    Route::post('/catalogue/{product}/media/{media}/delete', [CatalogueController::class, 'deleteMedia'])
        ->middleware(RequirePlatformPermission::class.':catalogue.manage')
        ->name('product.media.delete');

    /*
     * The front page's cast. Same permission as the catalogue and for the same
     * reason: deciding which shoe is on the front of the shop is a decision
     * about the shop, not about one branch, and a franchise manager has no
     * business making it for everybody.
     */
    Route::get('/front-page', [FrontPageController::class, 'edit'])
        ->middleware(RequirePlatformPermission::class.':catalogue.manage')
        ->name('front-page');
    Route::post('/front-page/{band}/add', [FrontPageController::class, 'add'])
        ->middleware(RequirePlatformPermission::class.':catalogue.manage')
        ->name('front-page.add');
    // The stepped sale's switch. Same permission and the same reasoning as the
    // bands above: the campaign is the chain's, not one branch's.
    Route::post('/front-page/sale', [FrontPageController::class, 'sale'])
        ->middleware(RequirePlatformPermission::class.':catalogue.manage')
        ->name('front-page.sale');
    Route::post('/front-page/{band}/reset', [FrontPageController::class, 'reset'])
        ->middleware(RequirePlatformPermission::class.':catalogue.manage')
        ->name('front-page.reset');
    Route::post('/front-page/placements/{placement}/remove', [FrontPageController::class, 'remove'])
        ->middleware(RequirePlatformPermission::class.':catalogue.manage')
        ->name('front-page.remove');
    Route::post('/front-page/placements/{placement}/move', [FrontPageController::class, 'move'])
        ->middleware(RequirePlatformPermission::class.':catalogue.manage')
        ->name('front-page.move');

    // Staff, on the other hand, are entirely the branch's — the bound tenant
    // scopes every row, and no form carries a branch id to edit.
    Route::get('/staff', [StaffController::class, 'index'])
        ->middleware(RequirePermission::class.':branch.staff.manage')
        ->name('staff');
    Route::post('/staff', [StaffController::class, 'store'])
        ->middleware(RequirePermission::class.':branch.staff.manage')
        ->name('staff.store');
    Route::post('/staff/{membership}', [StaffController::class, 'update'])
        ->middleware(RequirePermission::class.':branch.staff.manage')
        ->name('staff.update');
    Route::post('/staff/{membership}/remove', [StaffController::class, 'destroy'])
        ->middleware(RequirePermission::class.':branch.staff.manage')
        ->name('staff.remove');

    Route::get('/reports', [ReportController::class, 'branch'])
        ->middleware(RequirePermission::class.':report.view')
        ->name('reports');

    // «قیف فروش»: basket → order → gateway → paid, for this branch.
    Route::get('/reports/funnel', FunnelController::class)
        ->middleware(RequirePermission::class.':report.view')
        ->name('funnel');

    // §10's «Order Processing & Shipping Settings» — its own screen, because
    // the working calendar is not a branch's address.
    Route::get('/fulfilment', [FulfilmentSettingsController::class, 'edit'])
        ->middleware(RequirePermission::class.':branch.settings.manage')
        ->name('fulfilment');
    Route::post('/fulfilment', [FulfilmentSettingsController::class, 'update'])
        ->middleware(RequirePermission::class.':branch.settings.manage')
        ->name('fulfilment.update');
    Route::post('/fulfilment/methods', [FulfilmentSettingsController::class, 'storeMethod'])
        ->middleware(RequirePermission::class.':branch.settings.manage')
        ->name('fulfilment.methods.store');
    Route::post('/fulfilment/methods/{method}', [FulfilmentSettingsController::class, 'updateMethod'])
        ->middleware(RequirePermission::class.':branch.settings.manage')
        ->name('fulfilment.methods.update');
    Route::post('/fulfilment/methods/{method}/toggle', [FulfilmentSettingsController::class, 'toggleMethod'])
        ->middleware(RequirePermission::class.':branch.settings.manage')
        ->name('fulfilment.methods.toggle');

    Route::get('/settings', [SettingsController::class, 'edit'])
        ->middleware(RequirePermission::class.':branch.settings.manage')
        ->name('settings');
    Route::post('/settings', [SettingsController::class, 'update'])
        ->middleware(RequirePermission::class.':branch.settings.manage')
        ->name('settings.update');
});

/*
 * The marketplace, outside the branch group on purpose.
 *
 * None of it belongs to a branch — a vendor sells across the whole platform —
 * so there is no tenant to resolve, and a marketplace manager legitimately has
 * no branch at all. Every route names the platform permission it needs, so a
 * franchise manager reaching one of these addresses is refused rather than
 * shown somebody else's company.
 */
Route::middleware('auth:web')->group(function (): void {
    /*
     | Setting a member of staff's password — the owner's screen.
     |
     | `platform.password.manage`, which nothing but `Role::FULL_ACCESS` holds:
     | «فقط مدیر شرکت باید بتونه رمز عوض کنه حتی رمز ادمینهارو». Deliberately
     | *not* beside `/admin/staff`, which is `branch.staff.manage` — a branch
     | manager saying who works at their shop must not also be able to set an
     | administrator's password.
     |
     | **In the platform group, with no tenant resolved.** An account is not a
     | branch's property: the owner has to be able to set the password of
     | somebody who works at a shop they have never been to, and a platform
     | role legitimately has no branch at all. Put in the branch group by
     | mistake first, where `ResolveAdminTenant` refused the owner outright.
     */
    Route::get('/passwords', [StaffPasswordController::class, 'index'])
        ->middleware(RequirePlatformPermission::class.':platform.password.manage')
        ->name('passwords');
    Route::post('/passwords/{person}', [StaffPasswordController::class, 'update'])
        ->middleware(RequirePlatformPermission::class.':platform.password.manage')
        ->name('passwords.update');

    // `payment:test` from the panel: why a lender's button does not appear,
    // in the lender's own words. The platform administrators' screen — the
    // owner and `admin` — not a branch's. See GatewayCheckController.
    Route::get('/gateway-check', [GatewayCheckController::class, 'show'])
        ->middleware(RequirePlatformPermission::class.':platform.enquiry.manage')
        ->name('gateway-check');
    Route::post('/gateway-check', [GatewayCheckController::class, 'show'])
        ->middleware([RequirePlatformPermission::class.':platform.enquiry.manage', 'throttle:10,1'])
        ->name('gateway-check.run');

    Route::get('/reports/platform', [ReportController::class, 'platform'])
        ->middleware(RequirePlatformPermission::class.':report.view')
        ->name('reports.platform');

    Route::get('/vendors', [MarketplaceController::class, 'vendors'])
        ->middleware(RequirePlatformPermission::class.':vendor.view')
        ->name('vendors');
    Route::post('/vendors/{vendor}', [MarketplaceController::class, 'vendorStatus'])
        ->middleware(RequirePlatformPermission::class.':vendor.approve')
        ->name('vendor.status');
    Route::post('/vendor-offers/{offer}', [MarketplaceController::class, 'offerStatus'])
        ->middleware(RequirePlatformPermission::class.':vendor.offers.manage')
        ->name('vendor.offer.status');

    Route::get('/commissions', [MarketplaceController::class, 'commissions'])
        ->middleware(RequirePlatformPermission::class.':marketplace.commission.manage')
        ->name('commissions');
    Route::post('/commissions', [MarketplaceController::class, 'storeCommission'])
        ->middleware(RequirePlatformPermission::class.':marketplace.commission.manage')
        ->name('commissions.store');

    /*
     * The wholesale and franchise enquiries. Platform-scoped like the
     * marketplace above and for the same reason: somebody asking to open a
     * branch in Shiraz is not Shiraz's enquiry to answer.
     *
     * `platform.enquiry.manage` rather than a marketplace or a branch
     * permission — it is neither, and borrowing one of theirs would put this
     * screen in front of whoever happened to hold it.
     */
    /*
     * «مشتریان» — everybody who has ordered: name, telephone, birth date, and
     * a CSV of the same for an SMS panel. Platform-scoped: a customer is the
     * shop's, not a branch's.
     */
    Route::get('/customers', [CustomerController::class, 'index'])
        ->middleware(RequirePlatformPermission::class.':platform.customer.view')
        ->name('customers');
    Route::get('/customers/export', [CustomerController::class, 'export'])
        ->middleware(RequirePlatformPermission::class.':platform.customer.view')
        ->name('customers.export');

    Route::get('/enquiries', [EnquiryController::class, 'index'])
        ->middleware(RequirePlatformPermission::class.':platform.enquiry.manage')
        ->name('enquiries');
    Route::post('/enquiries/{enquiry}', [EnquiryController::class, 'update'])
        ->middleware(RequirePlatformPermission::class.':platform.enquiry.manage')
        ->name('enquiry.status');
    Route::post('/enquiries/{enquiry}/reply', [EnquiryController::class, 'reply'])
        ->middleware(RequirePlatformPermission::class.':platform.enquiry.manage')
        ->name('enquiry.reply');

    /*
     * The comment queue. Platform-scoped for the same reason the table has no
     * branch column: a comment is about the shoe, and the shoe is the same
     * shoe at every branch.
     *
     * `platform.comment.manage` and not `catalogue.manage` — deciding what a
     * shoe costs and deciding whether a stranger's sentence about it goes on
     * the site are two jobs, and a shop may want the second in other hands.
     */
    /*
     * «مقالات». Platform-scoped: an article is the shop's, and the shop is one
     * shop with several counters.
     *
     * `platform.article.manage` and not `catalogue.manage` — what the shop
     * sells and what the shop says are two jobs, and a shop may well want the
     * second in hands that have no business repricing a shoe.
     */
    Route::get('/articles', [ArticleController::class, 'index'])
        ->middleware(RequirePlatformPermission::class.':platform.article.manage')
        ->name('articles');
    Route::get('/articles/new', [ArticleController::class, 'create'])
        ->middleware(RequirePlatformPermission::class.':platform.article.manage')
        ->name('article.create');
    Route::post('/articles', [ArticleController::class, 'store'])
        ->middleware(RequirePlatformPermission::class.':platform.article.manage')
        ->name('article.store');
    // `/articles/new` is registered above this, so the fixed path wins — Laravel
    // matches in registration order, and «new» would otherwise be looked up as
    // an article's slug and 404.
    Route::get('/articles/{article}', [ArticleController::class, 'edit'])
        ->middleware(RequirePlatformPermission::class.':platform.article.manage')
        ->name('article.edit');
    Route::post('/articles/{article}', [ArticleController::class, 'update'])
        ->middleware(RequirePlatformPermission::class.':platform.article.manage')
        ->name('article.update');
    Route::post('/articles/{article}/delete', [ArticleController::class, 'destroy'])
        ->middleware(RequirePlatformPermission::class.':platform.article.manage')
        ->name('article.destroy');

    Route::get('/comments', [CommentController::class, 'index'])
        ->middleware(RequirePlatformPermission::class.':platform.comment.manage')
        ->name('comments');
    Route::post('/comments/{comment}', [CommentController::class, 'update'])
        ->middleware(RequirePlatformPermission::class.':platform.comment.manage')
        ->name('comment.status');
    // The article side of the same queue. A path of its own rather than a kind
    // in the body: the two are different tables, and a `kind` that arrived in
    // a form post is one typo away from moving the wrong row.
    Route::post('/comments/article/{comment}', [CommentController::class, 'updateArticleComment'])
        ->middleware(RequirePlatformPermission::class.':platform.comment.manage')
        ->name('comment.article.status');

    Route::get('/settlements', [MarketplaceController::class, 'settlements'])
        ->middleware(RequirePlatformPermission::class.':marketplace.settlement.view')
        ->name('settlements');
    Route::post('/settlements/{settlement}', [MarketplaceController::class, 'settlementAction'])
        ->middleware(RequirePlatformPermission::class.':marketplace.settlement.view')
        ->name('settlement.action');
});
