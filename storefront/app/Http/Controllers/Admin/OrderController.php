<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Audit;
use App\Models\DiscountRedemption;
use App\Models\Order;
use App\Models\Payment;
use App\Models\ShippingMethod;
use App\Rules\TrackingNumber;
use App\Support\Admin\DateRange;
use App\Support\Catalogue\OfferPrice;
use App\Support\Checkout\CannotFulfil;
use App\Support\Checkout\SettleOrder;
use App\Support\Fulfilment\FulfilmentSettings;
use App\Support\Fulfilment\Promise;
use App\Support\Payments\Gateways;
use App\Support\Payments\Lender;
use App\Support\Search;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The branch's orders — §4 and §24.
 *
 * No branch condition anywhere in this file: Order is branch-scoped, so a
 * Shiraz manager quoting a Tehran order's number gets a 404 from the model
 * layer rather than a page. That is «changing an id in the URL must not work»,
 * enforced where it cannot be forgotten — including in the bulk action below,
 * where a list of ids arrives straight from a form and the scope is the only
 * thing standing between it and somebody else's shop.
 *
 * **What §4 asks for and is not here**, so that nobody has to read the whole
 * file to find out: a general refund/exchange workflow. (The printed invoice
 * and the shipping label were on this list too; they are `invoice()` and
 * `label()` now, each a page of its own under `admin/print/`.)
 *
 * That is no longer quite true either and the change is worth knowing: there is
 * now **one** return in the schema — `order_items.returned_quantity`, driven
 * by `ReturnsController`, and **only for orders paid through اسنپ‌پی**, whose
 * `update` service is what a return has to be told to. A card order still
 * cancels whole, because reversing part of a ZarinPal payment is a
 * conversation with ZarinPal this shop does not have, and a button that took
 * stock back without moving money would be exactly the pretence this
 * paragraph was written about. Filtering by seller and by
 * shipping method is missing for the same reason: the order line carries no
 * vendor and the order carries no shipping method.
 */
class OrderController extends Controller
{
    /** How many rows a page may hold — §24's «adjustable page size». */
    private const PAGE_SIZES = [20, 50, 100];

    public function index(Request $request): View
    {
        $range = $request->filled('range') ? DateRange::fromRequest($request) : null;

        $orders = $this->filtered($request, $range)
            ->with('latestPayment')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return view('admin.orders', [
            'orders' => $orders,
            'awaiting' => Order::query()->awaitingDispatch()->count(),
            'awaitingLate' => Order::query()->awaitingDispatch()->where('placed_at', '<', now()->subDay())->count(),
            'statuses' => Order::statusLabels(),
            'range' => $range,
            'filters' => [
                'q' => (string) $request->query('q', ''),
                'status' => (string) $request->query('status', ''),
                'payment' => (string) $request->query('payment', ''),
                'gateway' => (string) $request->query('gateway', ''),
                'sort' => $this->sort($request),
                'dir' => $this->direction($request),
                'per' => $this->perPage($request),
            ],
            'sizes' => self::PAGE_SIZES,
            // Every gateway an order of this shop has ever been sent to, so
            // the filter can find attempts at one that has since been
            // switched off as well as at the ones that are live.
            'gateways' => Payment::query()
                ->whereIn('order_id', Order::query()->select('id'))
                ->where('gateway', '!=', 'panel')
                ->distinct()
                ->orderBy('gateway')
                ->pluck('gateway')
                ->mapWithKeys(fn (string $name) => [$name => (new Payment(['gateway' => $name]))->gatewayLabel()])
                ->all(),
            // What a bulk action may move an order to. The transitions
            // themselves are still checked one order at a time below.
            'bulkTargets' => [
                Order::PAID => Order::statusLabels()[Order::PAID],
                Order::SHIPPED => Order::statusLabels()[Order::SHIPPED],
                Order::DELIVERED => Order::statusLabels()[Order::DELIVERED],
                Order::CANCELLED => Order::statusLabels()[Order::CANCELLED],
            ],
        ]);
    }

    /**
     * The list, filtered and sorted — one place, so the screen, the export and
     * «select everything that matches» cannot disagree about what the current
     * view actually is.
     *
     * @return Builder<Order>
     */
    private function filtered(Request $request, ?DateRange $range): Builder
    {
        $q = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', '');
        $payment = (string) $request->query('payment', '');
        $gateway = (string) $request->query('gateway', '');

        return Order::query()
            ->when($q !== '', function (Builder $builder) use ($q): void {
                // Folded on both sides. Folding one and not the other fails
                // for exactly the rows somebody typed on a different keyboard,
                // and nobody can see why — see «Persian is typed three ways».
                $needle = '%'.fold_persian($q).'%';

                $builder->where(function (Builder $inner) use ($needle): void {
                    $inner->where(Search::fold('number'), 'ilike', $needle)
                        ->orWhere(Search::fold('contact_name'), 'ilike', $needle)
                        ->orWhere(Search::fold('contact_phone'), 'ilike', $needle)
                        ->orWhere(Search::fold('tracking_number'), 'ilike', $needle)
                        // **The gateway's transaction id, which is the number
                        // somebody else quotes.** اسنپ‌پی require it: «تراکنش
                        // آیدی ارسال شده توسط پذیرنده لازم است در پنل ادمین
                        // سایت پذیرنده نمایش داده شود و قابلیت جستجو در قسمت
                        // سفارشات داشته باشد». It is the one identifier the
                        // shop and a lender have in common, so when their
                        // support desk asks about a purchase, this is what
                        // they ask with — and until now it matched nothing.
                        ->orWhereHas('payments', fn (Builder $paid) => $paid->where(Search::fold('authority'), 'ilike', $needle));
                });
            })
            ->when(array_key_exists($status, Order::statusLabels()), fn (Builder $b) => $b->where('status', $status))
            // Every value this column really holds. `refunded` was missing, so
            // an order whose money had been given back could not be filtered
            // for at all — see Order::paymentLabels().
            ->when(in_array($payment, array_keys(Order::paymentLabels()), true), fn (Builder $b) => $b->where('payment_status', $payment))
            // «از طریق چه درگاهی» — every order that was sent to this
            // gateway at least once, paid or not, which is the set somebody
            // looking for a gateway fault needs.
            ->when($gateway !== '', fn (Builder $b) => $b->whereHas('payments', fn (Builder $paid) => $paid->where('gateway', $gateway)))
            ->when($range !== null, fn (Builder $b) => $b->whereBetween('placed_at', [$range->from, $range->to]))
            ->orderBy($this->sort($request), $this->direction($request));
    }

    /** Only columns that mean something to sort by, named rather than taken. */
    private function sort(Request $request): string
    {
        $sort = (string) $request->query('sort', 'placed_at');

        return in_array($sort, ['placed_at', 'grand_total', 'number'], true) ? $sort : 'placed_at';
    }

    private function direction(Request $request): string
    {
        return $request->query('dir') === 'asc' ? 'asc' : 'desc';
    }

    private function perPage(Request $request): int
    {
        $per = (int) $request->query('per', 20);

        return in_array($per, self::PAGE_SIZES, true) ? $per : 20;
    }

    public function show(Order $order, Promise $promise, Gateways $gateways): View
    {
        $settings = FulfilmentSettings::for($order->branch);

        return view('admin.order', [
            // The line's shoe and its photographs come with it: «باید عکس محصول
            // سفارش داده شده … نمایش داده بشه تا بدونیم کدوم محصولو سفارش
            // داده» — see OrderItem::photoPath().
            'order' => $order->load('items.variant.product.media', 'customer'),

            // §5's «Overdue» is derived, never stored: a stored flag needs
            // something to set it, and that something will not have run on the
            // morning somebody opens this screen.
            'overdue' => $promise->isOverdue($order),

            // §7's Mark-as-Shipped offers the branch's own methods.
            'methods' => ShippingMethod::where('branch_id', $order->branch_id)
                ->where('is_active', true)
                ->orderBy('id')
                ->get(),

            // §6's money, from the payments table rather than from the
            // order's own `payment_status`: that column says whether it is
            // paid, and this says by what and with which reference.
            'receipt' => $order->payments()->where('status', Payment::PAID)->latest('id')->first(),
            'attempts' => $order->payments()->latest('id')->get(),

            // The settled instalment payment, if this order has one. It is
            // what the return card is drawn from, and it is asked for by
            // gateway *and* status: an order that opened an اسنپ‌پی attempt and
            // was then paid by card has a row for each, and only one of them
            // is the money.
            'instalment' => $instalment = $order->settledInstalment(),

            // **How long until SnappPay will take another `update`.** Their
            // rule is «بین هر آپدیت حداقل ۳۰ ثانیه», and `ReturnsController`
            // enforces it — but a member of staff finding that out by filling
            // the form in and being refused is the screen keeping a rule to
            // itself. Drawn instead, where the button is. Zero means now.
            'instalmentWait' => $instalment !== null && ($lender = $gateways->named($instalment->gateway)) instanceof Lender
                ? $lender->secondsUntilAnotherUpdate($instalment)
                : 0,

            // Whether this lender will take a partial return of this order at
            // all — ترب‌پی will not update a discounted one — said on the card
            // rather than discovered by filling the form in.
            'instalmentRefusesUpdate' => $instalment !== null && ($lender = $gateways->named($instalment->gateway)) instanceof Lender
                ? $lender->refusesUpdate($order)
                : null,

            'delaysEnabled' => (bool) ($settings['delays_enabled'] ?? true),
            'maxDelay' => (int) ($settings['max_delay_days'] ?? 7),
            // §4's «complete timeline/history». The trail is append-only and
            // already written by the model on every change, so this is a read
            // rather than a second record that could disagree with the first.
            'trail' => Audit::where('auditable_type', Order::class)
                ->where('auditable_id', $order->id)
                ->with('actor')
                ->latest('id')
                ->limit(50)
                ->get(),
        ]);
    }

    /** The windows the status sheet offers, in days. */
    public const SHEET_WINDOWS = [0 => 'همهٔ ارسال‌نشده‌ها', 1 => '۲۴ ساعت اخیر', 2 => '۲ روز اخیر', 7 => 'یک هفته اخیر'];

    /**
     * «تعیین وضعیت سفارش‌ها» — every order of a window, grouped by day.
     *
     * «کل سفارش‌های اون روز … ۲۴ ساعت یکبار دسته‌بندی بشه و … برای ۲۴ ساعت
     * آخر یا دو روز آخر یا یک هفته آخر خروجی بگیریم … اسم کالا با رنگش، نام
     * سفارش‌دهنده، سایز کالایی که سفارش داده و آدرسش». One row per line
     * bought, under a heading per Tehran day, newest day first. The current
     * status is printed and a blank box beside it, because the sheet is for
     * walking the shelves with a pen.
     *
     * **Only orders confirmed and not yet sent** (`Order::awaitingDispatch()`),
     * at the client's word the next day: «فقط تأیید شدن و ارسال نشدن … هر ۲۴
     * ساعت هی باید برای ما بیاد بالا». So an order stays on the sheet, day after
     * day, until it is marked sent; the default window is all of them, and the
     * three windows narrow by when it was placed. This branch's orders only —
     * the same global scope as the list.
     */
    public function sheet(Request $request): View
    {
        $days = (int) $request->query('days', 0);
        $days = array_key_exists($days, self::SHEET_WINDOWS) ? $days : 0;

        $orders = Order::query()
            ->awaitingDispatch()
            ->whereNotNull('placed_at')
            ->when($days > 0, fn ($q) => $q->where('placed_at', '>=', now()->subDays($days)))
            ->with(['items.variant.product.variants'])
            ->orderByDesc('placed_at')
            ->get();

        return view('admin.print.status', [
            'days' => $days,
            'windows' => self::SHEET_WINDOWS,
            'byDay' => $orders->groupBy(fn (Order $o) => $o->placed_at->copy()->setTimezone('Asia/Tehran')->toDateString()),
            'count' => $orders->count(),
        ]);
    }

    /**
     * The label was printed: count it and stamp the time.
     *
     * Posted by the label page itself on the browser's `afterprint` — a print
     * from its button or from the browser's own menu — not on opening it, so
     * looking at a label to check an address does not set off a warning that
     * it went out. A plain write, not through the model: it is a record about
     * the paper, and saving the order would stamp `updated_at` and fire every
     * observer an order has (its text messages among them).
     */
    public function labelPrinted(Order $order): JsonResponse
    {
        // One clock for both stamps — the application's, not the database's,
        // whose `now()` may sit in another time zone.
        $now = now();

        Order::query()->whereKey($order->getKey())->update([
            'label_print_count' => DB::raw('label_print_count + 1'),
            'label_last_printed_at' => $now,
        ]);

        Order::query()->whereKey($order->getKey())
            ->whereNull('label_first_printed_at')
            ->update(['label_first_printed_at' => $now]);

        return response()->json(['count' => (int) $order->fresh()->label_print_count]);
    }

    /**
     * The address label — «یک طرف ادرس خودمون باشه، یک طرفم ادرس مشتری».
     *
     * A page of its own rather than a print stylesheet on the order screen:
     * the screen is a working surface with a dozen forms on it, and what goes
     * on the parcel is two addresses and a number. It prints itself when it
     * opens, and reads the same whether or not the print dialog is taken.
     *
     * **The sender is the branch, falling back to the shop's own address.** A
     * franchise posts from its own counter; central, whose row may carry no
     * address, posts from the one on the contact page.
     */
    public function label(Order $order): View
    {
        $sender = $this->sender($order);

        // The central shop's parcels go out from the office, and a courier
        // reads this half: its postal code and the number they should ring.
        // A franchise sends from its own counter, with its own phone.
        if (! $order->branch || $order->branch->type === 'central') {
            $sender['phone'] = (string) config('storefront.contact.office_phone', $sender['phone']);
            $sender['postal_code'] = (string) config('storefront.contact.office_postal_code', '');
        }

        return view('admin.print.label', [
            'order' => $order->load('items', 'shippingMethod'),
            'sender' => $sender,
        ]);
    }

    /**
     * The invoice the shop prints for itself — «یک خروجی فاکتور داشته باشیم
     * برای پرینت گرفتن خودمون».
     *
     * Everything about the money on one sheet: what was bought and at what
     * price, the discount, the delivery, the total, whether it was paid in
     * one go or on instalments, and for an instalment purchase the amount
     * paid up front and the date each instalment falls due. Plus every
     * payment attempt's reference, because the sheet is what somebody
     * reconciles a statement against.
     */
    public function invoice(Order $order): View
    {
        return view('admin.print.invoice', [
            'order' => $order->load('items.variant.product.media', 'shippingMethod'),
            'sender' => $this->sender($order),
            'receipt' => $order->payments()->where('status', Payment::PAID)->latest('id')->first(),
            'plan' => $order->instalmentPlan(),
            'instalment' => $order->isInstalment(),
            // The code by name, because «تخفیف ۲۰۰٬۰۰۰» on a sheet says how
            // much and not why.
            'code' => DiscountRedemption::where('order_id', $order->id)->with('code')->first()?->code?->code,
        ]);
    }

    /**
     * Write down how an instalment purchase is being repaid.
     *
     * Nothing the lender sends this shop carries the schedule — see the
     * migration that made room for it — so it is typed here, off their panel
     * or off the agreement at the counter, and the invoice prints it as typed.
     * Money in Toman as everywhere else in the panel; dates are the panel's
     * own date fields, which post `Y-m-d` under the Persian calendar drawn
     * over them.
     *
     * Clearing every box removes the plan, which is how a plan written on the
     * wrong order is taken back.
     */
    public function plan(Request $request, Order $order): RedirectResponse
    {
        $input = $request->validate([
            'down_payment' => ['nullable', 'string', 'max:30'],
            'instalments' => ['array', 'max:24'],
            'instalments.*.due' => ['nullable', 'date'],
            'instalments.*.amount' => ['nullable', 'string', 'max:30'],
        ], [], ['instalments.*.due' => 'تاریخ سررسید', 'down_payment' => 'پیش‌پرداخت']);

        $rows = [];

        foreach ($input['instalments'] ?? [] as $i => $row) {
            $due = $row['due'] ?? null;
            $amount = OfferPrice::rial($row['amount'] ?? null);

            if ($due === null && $amount === null) {
                continue;
            }

            // Half a row is a mistake rather than a value: an instalment with
            // no date cannot fall due, and one with no amount prints a blank
            // where the money goes.
            if ($due === null || $amount === null) {
                return redirect()->route('admin.order', $order)
                    ->withErrors(['instalments' => 'قسط '.fa_number($i + 1).' هم تاریخ می‌خواهد و هم مبلغ.'])
                    ->withInput();
            }

            $rows[] = ['due' => CarbonImmutable::parse($due)->toDateString(), 'amount' => $amount];
        }

        $down = OfferPrice::rial($input['down_payment'] ?? null) ?? 0;

        $order->forceFill([
            'instalment_plan' => ($rows === [] && $down === 0)
                ? null
                : ['down_payment' => $down, 'instalments' => $rows],
        ])->save();

        return redirect()->route('admin.order', $order)
            ->with('status', $rows === [] && $down === 0 ? 'برنامهٔ اقساط برداشته شد.' : 'برنامهٔ اقساط ثبت شد.');
    }

    /**
     * Who the parcel is from: the branch's own counter, or the shop's.
     *
     * @return array{name: string, address: string, phone: string}
     */
    private function sender(Order $order): array
    {
        $branch = $order->branch;

        return [
            'name' => 'ویکی پلاس'.($branch && $branch->type !== 'central' && $branch->name ? ' — '.$branch->name : ''),
            'address' => $branch?->address
                ? collect([$branch->province, $branch->city, $branch->address])->filter()->implode('، ')
                : (string) config('storefront.contact.address'),
            'phone' => (string) ($branch?->phone ?: config('storefront.contact.phone')),
        ];
    }

    /**
     * Move an order on.
     *
     * Paying and cancelling are not status edits — they move stock, so they go
     * through SettleOrder, which is the only thing besides the checkout that
     * touches a shelf. Shipping and delivering are just where the parcel is.
     */
    public function update(Request $request, Order $order, SettleOrder $settle): RedirectResponse
    {
        $to = $request->validate([
            'status' => ['required', Rule::in([Order::PAID, Order::SHIPPED, Order::DELIVERED, Order::CANCELLED])],
        ])['status'];

        $back = redirect()->route('admin.order', $order);

        if (! $this->allowed($order, $to)) {
            return $back->withErrors(['status' => "از «{$order->statusLabel()}» نمی‌شود به این وضعیت رفت."]);
        }

        if ($this->needsTheLender($order, $to)) {
            return $back->withErrors(['status' => 'این سفارش اقساطی اسنپ‌پی است؛ از کارت «لغو سفارش» لغو کن تا به اسنپ‌پی هم اعلام شود.']);
        }

        $this->move($order, $to, $settle, $request->user()->name);

        return $back->with('status', 'وضعیت سفارش به‌روز شد.');
    }

    /**
     * The money arrived.
     *
     * §21's «پرداخت شد» used to be a bare status button: it moved the column
     * and recorded nothing else. For a shop whose orders are mostly paid at
     * the door that is the wrong shape — money arriving is an **event**, with
     * an hour and a method and sometimes a reference somebody will be asked
     * for later. A real checkout writes a `payments` row; the panel's own
     * button wrote none, so an order settled by staff had a thinner record
     * than one settled by a customer.
     *
     * `SettleOrder::paid` is still what sells the stock — this only puts the
     * receipt beside it, in the same transaction, so the two cannot disagree.
     */
    public function pay(Request $request, Order $order, SettleOrder $settle): RedirectResponse
    {
        $back = redirect()->route('admin.order', $order);

        // §18's duplicate click. Saying what is already true beats an error
        // and beats selling the same pair twice.
        if ($order->status === Order::PAID) {
            return $back->with('status', 'این سفارش از قبل پرداخت‌شده ثبت شده بود؛ چیزی تغییر نکرد.');
        }

        if (! $this->allowed($order, Order::PAID)) {
            return $back->withErrors(['status' => "سفارشی که «{$order->statusLabel()}» است را نمی‌شود پرداخت‌شده ثبت کرد."]);
        }

        $input = $request->validate([
            'method' => ['required', Rule::in(array_keys(Order::methodLabels()))],
            'reference' => ['nullable', 'string', 'max:60'],
        ]);

        // A `nullable` rule does not put the key in the validated array when
        // the field was not submitted, so reading it directly is a 500 for any
        // caller that omits it — the card always posts it, which is exactly
        // why nobody would have found this by clicking. Same remedy as
        // `FulfilmentController::ship`, which learned it first.
        $input += ['reference' => null];

        try {
            DB::transaction(function () use ($order, $input, $settle): void {
                $settle->paid($order);

                $order->forceFill(['payment_method' => $input['method']])->save();

                Payment::create([
                    'order_id' => $order->id,
                    // Not a gateway — this money did not come through one, and
                    // saying «zarinpal» here would be a lie in the one table the
                    // shop reconciles against.
                    'gateway' => 'panel',
                    'authority' => 'PANEL-'.Str::upper(Str::random(26)),
                    'amount' => $order->grand_total,
                    'status' => Payment::PAID,
                    'ref_id' => $input['reference'] ?: null,
                    'paid_at' => now(),
                ]);
            });
        } catch (CannotFulfil $e) {
            // A lapsed order sells out of what is on the shelf now, and the
            // shelf may no longer have it.
            return $back->withErrors(['status' => 'رزرو این سفارش آزاد شده بود و حالا موجودی کافی نیست: '.$e->getMessage()]);
        }

        return $back->with('status', 'پرداخت ثبت شد و موجودی فروخته شد.');
    }

    /**
     * The order is off, and **why** is part of the record.
     *
     * `SettleOrder::cancelled` has always taken a reason and the panel has
     * always thrown it away, passing «Cancelled in the panel by …» instead —
     * so «چرا این لغو شد؟» had no answer a month later. The reason is required
     * here for that one purpose: it is the only part of a cancellation nobody
     * can reconstruct afterwards.
     */
    public function cancel(Request $request, Order $order, SettleOrder $settle): RedirectResponse|View
    {
        $back = redirect()->route('admin.order', $order);

        if ($order->status === Order::CANCELLED) {
            return $back->with('status', 'این سفارش از قبل لغو شده بود؛ چیزی تغییر نکرد.');
        }

        if (! $this->allowed($order, Order::CANCELLED)) {
            return $back->withErrors(['reason' => "سفارشی که «{$order->statusLabel()}» است را از اینجا نمی‌شود لغو کرد."]);
        }

        // **An instalment order is cancelled at اسنپ‌پی first, or not at all.**
        // This button used to cancel it here only — stock back, «لغو شد» — and
        // SnappPay never heard, so the shopper's instalments kept running; it
        // is what their certification failed the shop on. It is the button
        // anybody presses, so it hands over to the one that tells them,
        // two-step confirmation and all, rather than refusing.
        if ($order->settledInstalment() !== null) {
            return app()->call([app(ReturnsController::class), 'cancel'], ['order' => $order]);
        }

        $input = $request->validate([
            'reason' => ['required', 'string', 'max:200'],
        ]);

        $settle->cancelled($order, $input['reason']);

        $order->forceFill(['staff_note' => trim($order->staff_note."\nعلت لغو: ".$input['reason'])])->save();

        return $back->with('status', 'سفارش لغو شد و موجودی رزروشده برگشت.');
    }

    /**
     * It reached the customer.
     *
     * The hour is editable and cannot be in the future, exactly as the
     * handover's is — a delivery that has not happened yet is not a delivery,
     * and §2's promise is judged against when it actually arrived.
     */
    public function deliver(Request $request, Order $order): RedirectResponse
    {
        $back = redirect()->route('admin.order', $order);

        if ($order->status === Order::DELIVERED) {
            return $back->with('status', 'این سفارش از قبل تحویل‌شده ثبت شده بود؛ چیزی تغییر نکرد.');
        }

        if (! $this->allowed($order, Order::DELIVERED)) {
            return $back->withErrors(['delivered_at' => "سفارشی که «{$order->statusLabel()}» است را نمی‌شود تحویل‌شده ثبت کرد."]);
        }

        $input = $request->validate([
            'delivered_at' => ['nullable', 'date', 'before_or_equal:now'],
        ]);

        $order->forceFill([
            'status' => Order::DELIVERED,
            'actual_delivered_at' => CarbonImmutable::parse($input['delivered_at'] ?? 'now'),
        ])->save();

        return $back->with('status', 'تحویل ثبت شد.');
    }

    /**
     * The tracking number and the shop's own note — §4's «Add/edit tracking
     * number» and «Internal notes».
     *
     * Separate from the status move on purpose: writing a tracking number is
     * not a change of state, and folding the two into one form is how somebody
     * correcting a typo in a code accidentally marks a parcel delivered.
     */
    public function annotate(Request $request, Order $order): RedirectResponse
    {
        $request->merge(['tracking_number' => TrackingNumber::normalise($request->input('tracking_number'))]);

        $fields = $request->validate([
            'tracking_number' => TrackingNumber::rules(),
            'staff_note' => ['nullable', 'string', 'max:2000'],
        ], ['tracking_number.regex' => TrackingNumber::message()]);

        // `??`, not just `?:` — a `nullable` rule does not put the key in the
        // validated array when the field was never submitted at all, so
        // reading it directly is a 500 for any form that posts one of the two.
        $order->update([
            'tracking_number' => trim($fields['tracking_number'] ?? '') ?: null,
            'staff_note' => trim($fields['staff_note'] ?? '') ?: null,
        ]);

        return redirect()->route('admin.order', $order)->with('status', 'یادداشت و رهگیری ذخیره شد.');
    }

    /**
     * «سفارش تستی» on or off. Only the flag moves: the order keeps its lines,
     * its payments and its stock exactly as they are, and stays in the list.
     * What changes is that `Order::counted()` — the dashboard, the reports and
     * the funnel — stops counting it.
     */
    public function markTest(Request $request, Order $order): RedirectResponse
    {
        $order->update(['is_test' => $request->boolean('is_test')]);

        return redirect()->route('admin.order', $order)->with('status', $order->is_test
            ? 'این سفارش تستی علامت خورد و در گزارش‌ها شمرده نمی‌شود.'
            : 'علامت تستی برداشته شد؛ این سفارش دوباره در گزارش‌ها شمرده می‌شود.');
    }

    /**
     * §24's «bulk actions». One target status for every order ticked.
     *
     * **Each order is still checked on its own.** A bulk move is a convenience,
     * not a way around the transition rules: an already-paid order in the
     * selection is skipped rather than paid twice, and the reply says how many
     * were skipped rather than reporting a clean sweep. Silence about the ones
     * that did not move is the failure mode this whole repository keeps being
     * bitten by.
     */
    public function bulk(Request $request, SettleOrder $settle): RedirectResponse
    {
        $input = $request->validate([
            'status' => ['required', Rule::in([Order::PAID, Order::SHIPPED, Order::DELIVERED, Order::CANCELLED])],
            'orders' => ['required', 'array', 'max:200'],
            'orders.*' => ['integer'],
        ]);

        // `whereIn` on a branch-scoped model: ids from another shop match
        // nothing rather than being moved by somebody who guessed them.
        $orders = Order::whereIn('id', $input['orders'])->get();

        $moved = 0;
        $skipped = 0;

        foreach ($orders as $order) {
            // An instalment order is never cancelled in bulk: its cancel is a
            // call to اسنپ‌پی with a confirmation screen of its own.
            if (! $this->allowed($order, $input['status']) || $this->needsTheLender($order, $input['status'])) {
                $skipped++;

                continue;
            }

            try {
                $this->move($order, $input['status'], $settle, $request->user()->name);
            } catch (CannotFulfil) {
                // A lapsed order whose shoes have since sold: left as it was.
                $skipped++;

                continue;
            }

            $moved++;
        }

        $said = fa_number($moved).' سفارش جابه‌جا شد.';

        if ($skipped > 0) {
            $said .= ' '.fa_number($skipped).' سفارش از وضعیت فعلی‌شان نمی‌توانستند به این وضعیت بروند و دست‌نخورده ماندند.';
        }

        return redirect()->back()->with('status', $said);
    }

    /**
     * §24's «export». The current view, not the whole table — a filtered
     * screen whose export ignores the filter is a spreadsheet nobody can trust.
     *
     * Streamed, so a hundred thousand orders do not become a hundred thousand
     * orders in memory. The BOM is what makes Excel open UTF-8 Persian as
     * Persian instead of as mojibake; without it this file is unreadable in
     * the one program most likely to open it.
     */
    public function export(Request $request): StreamedResponse
    {
        $range = $request->filled('range') ? DateRange::fromRequest($request) : null;
        $query = $this->filtered($request, $range);

        $name = 'orders-'.now()->format('Y-m-d-His').'.csv';

        return response()->streamDownload(function () use ($query): void {
            $out = fopen('php://output', 'w');

            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, ['شماره', 'تاریخ', 'مشتری', 'تلفن', 'وضعیت', 'پرداخت', 'رهگیری', 'مبلغ', 'درگاه', 'نتیجه آخرین پرداخت', 'علت']);

            $query->with('latestPayment')->chunk(500, function ($orders) use ($out): void {
                foreach ($orders as $order) {
                    $attempt = $order->latestPayment;

                    fputcsv($out, [
                        $order->number,
                        $order->placed_at?->format('Y-m-d H:i'),
                        $order->contact_name,
                        $order->contact_phone,
                        $order->statusLabel(),
                        $order->payment_status,
                        $order->tracking_number,
                        $order->grand_total,
                        $attempt?->gatewayLabel(),
                        $attempt?->outcomeLabel(),
                        $attempt?->failure,
                    ]);
                }
            });

            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** The one place a status actually changes, so both routes agree. */
    private function move(Order $order, string $to, SettleOrder $settle, string $by): void
    {
        match ($to) {
            Order::PAID => $settle->paid($order),
            Order::CANCELLED => $settle->cancelled($order, "Cancelled in the panel by {$by}."),
            default => $order->update(['status' => $to]),
        };
    }

    /** A cancel that only اسنپ‌پی's `cancel` may make — see `cancel()`. */
    private function needsTheLender(Order $order, string $to): bool
    {
        return $to === Order::CANCELLED && $order->settledInstalment() !== null;
    }

    /**
     * Which moves make sense from where.
     *
     * Written out rather than inferred, because "any status to any status" is
     * how an order that was already paid gets marked paid again and sells the
     * same stock twice.
     */
    private function allowed(Order $order, string $to): bool
    {
        return match ($order->status) {
            Order::PLACED => in_array($to, [Order::PAID, Order::CANCELLED], true),
            Order::PAID => in_array($to, [Order::SHIPPED, Order::CANCELLED], true),
            Order::SHIPPED => $to === Order::DELIVERED,
            default => false,
        };
    }
}
