@extends('layouts.admin')

@section('title', 'سفارش '.$order->number)

{{--
    §21's full order page. On a phone this is the whole screen and the actions
    sit at its foot, which is «Persistent primary actions should remain
    reachable near the bottom of the screen» — on a telephone held in one hand,
    the top of a long order is the hardest place to reach.

    §4's list of what an order must contain, against what this one has:
    number, customer, phone, address, items with variant, size, quantity, unit
    price, discounts, shipping, total, payment method and status, tracking
    number, internal notes and the timeline — all present. Seller and shipping
    method are not: the order line carries no vendor and the order carries no
    shipping method, so they are absent rather than blank.
--}}

@php
    $moves = [
        \App\Models\Order::PLACED => [\App\Models\Order::PAID, \App\Models\Order::CANCELLED],
        \App\Models\Order::PAID => [\App\Models\Order::SHIPPED, \App\Models\Order::CANCELLED],
        \App\Models\Order::SHIPPED => [\App\Models\Order::DELIVERED],
    ][$order->status] ?? [];

    $labels = \App\Models\Order::statusLabels();

    // §32's «explain the consequence, not merely ask "Are you sure?"» now lives
    // on each card, in the line above its own button, where it is read before
    // the button is pressed rather than in a dialog after.
@endphp

@section('content')

<div class="vp-adm-grid">

    {{-- --- the goods --------------------------------------------------- --}}
    <section class="vp-adm-card vp-adm-span-2">
        <div class="vp-adm-card-head">
            <h2 class="vp-adm-card-title">اقلام</h2>
            <span class="vp-adm-card-more">{{ $order->placed_at ? fa_date($order->placed_at, true) : 'ثبت نشده' }}</span>
        </div>

        {{-- The two sheets this order prints — the invoice the shop keeps and
             the label that goes on the parcel. New tabs, so the working
             screen stays where it was. --}}
        {{-- «ساعت دقیق سفارش با تاریخ» — to the minute, in Tehran, where it
             is read first rather than as the card's small print. --}}
        @if ($order->placed_at)
            <p class="vp-adm-sub"><b>زمان ثبت سفارش:</b> {{ fa_moment($order->placed_at) }}</p>
        @endif

        <div class="vp-adm-print">
            <a class="vp-adm-mini" href="{{ route('admin.order.invoice', $order) }}" target="_blank" rel="noopener">چاپ فاکتور</a>
            <a class="vp-adm-mini" href="{{ route('admin.order.label', $order) }}" target="_blank" rel="noopener">چاپ برچسب آدرس</a>
            @if ($order->label_print_count > 0)
                <span class="vp-adm-badge is-placed" title="آخرین بار: {{ fa_moment($order->label_last_printed_at) }}">برچسب {{ fa_number($order->label_print_count) }} بار چاپ شده</span>
            @endif
            <a class="vp-adm-mini" href="{{ route('admin.orders.sheet') }}" target="_blank" rel="noopener">تعیین وضعیت سفارش‌ها</a>
        </div>

        <table class="vp-admin-table">
            <thead><tr><th>عکس</th><th>کالا</th><th>کد</th><th>سایز</th><th>تعداد</th><th>واحد</th><th>جمع</th></tr></thead>
            <tbody>
            @foreach ($order->items as $item)
                <tr>
                    {{-- «باید عکس محصول سفارش داده شده … نمایش داده بشه تا
                         بدونیم کدوم محصولو سفارش داده». Colour cannot be
                         chosen on the shop for now, and a colourway's title is
                         often word for word its sibling's, so the photograph is
                         what says which box to take.

                         **It opens the shoe on the shop, not in the panel** —
                         «روش میزنیم بره رو همون محصول تو فروشگاه». What the
                         person packing an order wants to see is the listing a
                         customer saw: every photograph, the sizes, the price as
                         it is published. The panel's own edit screen is still
                         one tap away, on the title beside it, so neither is
                         lost.

                         A line whose product has been deleted has no variant —
                         `variant_id` is nullOnDelete() and the line keeps its
                         own title and price — so there is nothing to link to
                         and the cell says so rather than pointing at a 404. --}}
                    <td class="vp-adm-line-shot" data-label="">
                        @if ($shoe = $item->variant?->product)
                            <a class="vp-adm-line-card" href="{{ storefront_route('product', $shoe) }}"
                               target="_blank" rel="noopener">
                                @if ($photo = $item->photoPath())
                                    <img src="{{ photo_thumb($photo) }}" alt="{{ $item->titleWithColour() }}" loading="lazy">
                                @else
                                    <span class="vp-adm-line-noshot">بدون عکس</span>
                                @endif
                                <span class="vp-adm-line-go">در فروشگاه ↗</span>
                            </a>
                        @else
                            <small>بدون عکس</small>
                        @endif
                    </td>
                    <td>
                        @if ($item->variant?->product_id)
                            <a href="{{ route('admin.product.edit', $item->variant->product_id) }}"
                               target="_blank" rel="noopener">{{ $item->titleWithColour() }}</a>
                        @else
                            {{ $item->titleWithColour() }}
                        @endif
                    </td>
                    {{-- §26: «Technical identifiers such as SKUs may use LTR
                         isolation within RTL UI» — without it a code ending in
                         digits reorders itself against the Persian around it. --}}
                    <td><bdi dir="ltr">{{ $item->sku }}</bdi></td>
                    <td>{{ $item->size_value }}</td>
                    {{-- What was bought, and — only when some of it came
                         back — what is left beside it. The line itself never
                         changes: it is the receipt, and a return is a second
                         fact rather than a correction of the first. --}}
                    <td>
                        {{ fa_number($item->quantity) }}
                        @if ($item->returned_quantity > 0)
                            <br><small>{{ fa_number($item->returned_quantity) }} مرجوع شد</small>
                        @endif
                    </td>
                    <td><x-admin-secret>{{ toman($item->unit_price) }}</x-admin-secret></td>
                    <td><x-admin-secret>{{ toman($item->line_total) }}</x-admin-secret></td>
                </tr>
            @endforeach
            </tbody>
        </table>

        <ul class="vp-adm-list vp-adm-totals">
            <li><span>جمع اقلام</span><b><x-admin-secret>{{ toman($order->subtotal) }}</x-admin-secret></b></li>
            @if ($order->discount_total > 0)
                <li><span>تخفیف</span><b><x-admin-secret>−{{ toman($order->discount_total) }}</x-admin-secret></b></li>
            @endif
            <li><span>ارسال</span><b><x-admin-secret>{{ $order->shippingLabel() }}</x-admin-secret></b></li>
            @if ($order->shippingMethod)
                <li><span>روش ارسال</span><b>{{ $order->shippingMethod->name }}</b></li>
            @endif
            <li><span>مبلغ کل</span><b><x-admin-secret>{{ toman($order->grand_total) }} تومان</x-admin-secret></b></li>
        </ul>
    </section>

    {{-- --- who and where ----------------------------------------------- --}}
    <section class="vp-adm-card">
        <div class="vp-adm-card-head">
            <h2 class="vp-adm-card-title">مشتری</h2>
        </div>

        <ul class="vp-adm-list">
            <li><span>نام</span><b>{{ $order->contact_name }}</b></li>
            <li><span>تلفن</span><b><bdi dir="ltr">{{ $order->contact_phone }}</bdi></b></li>
            <li><span>وضعیت</span><b><span class="vp-adm-badge is-{{ $order->status }}">{{ $order->statusLabel() }}</span></b></li>
            @if ($order->reservationLapsed())
                {{-- The order is kept whole; only the hold on the shelf went,
                     fifteen minutes after the last thing the customer did. --}}
                <li><span>رزرو آزاد شد</span><b>{{ fa_date($order->reservation_released_at, true) }} — یک ساعت بدون پرداخت</b></li>
            @endif
            <li><span>پرداخت</span><b>{{ $order->paymentLabel() }}</b></li>
            @if ($order->payment_method)
                <li><span>روش پرداخت</span><b>{{ $order->methodLabel() }}</b></li>
            @endif
            {{-- «از طریق چه درگاهی می‌خواسته سفارشش رو پرداخت کنه» — the
                 gateway of the latest attempt, whatever came of it. --}}
            @if ($attempts->isNotEmpty() && $attempts->first()->gateway !== 'panel')
                <li><span>درگاه</span><b>{{ $attempts->first()->gatewayLabel() }}</b></li>
            @endif

            {{-- The gateway's own reference, which is what a customer quotes
                 on the telephone and the only thing that ties this order to a
                 line on the shop's ZarinPal statement. --}}
            @if ($receipt)
                <li><span>شماره پیگیری</span><b><bdi dir="ltr">{{ $receipt->ref_id }}</bdi></b></li>
                @if ($receipt->card_pan)
                    <li><span>کارت</span><b><bdi dir="ltr">{{ $receipt->card_pan }}</bdi></b></li>
                @endif

                {{-- **The transaction id, which is the number somebody else
                     quotes.** اسنپ‌پی require it on this screen and searchable
                     in the orders list, because it is the only identifier they
                     and this shop have in common: when their support desk asks
                     about a purchase, this is what they ask with. It is also
                     what the shopper is shown on their own order page. --}}
                <li><span>شمارهٔ تراکنش</span><b><bdi dir="ltr">{{ $receipt->authority }}</bdi></b></li>
            @endif
        </ul>

        {{-- Failed and abandoned attempts, listed rather than hidden. «چرا این
             سفارش دو بار پرداخت شد» has an answer only if the ones that did not
             work are on the record too. --}}
        @if ($attempts->isNotEmpty())
            {{-- Every attempt, newest first: which gateway, how much, what
                 came of it and — when the gateway refused — its own reason,
                 verbatim. «اگر … تا مرحله پرداخت رفت ولی پرداختش نکرد …
                 بفهمم مشکل از کجا بوده»: a refusal points at the gateway or
                 its settings, a cancel at the shopper, and an attempt that
                 never came back at a page that would not load or a tab that
                 was closed. --}}
            <p class="vp-adm-form-label">تلاش‌های پرداخت</p>
            <ol class="vp-adm-attempts">
                @foreach ($attempts as $attempt)
                    <li>
                        <div class="vp-adm-attempt-head">
                            <b>{{ $attempt->gatewayLabel() }}</b>
                            <span class="vp-adm-badge is-{{ $attempt->outcomeTone() }}">{{ $attempt->outcomeLabel() }}</span>
                        </div>
                        <small>
                            {{ fa_date($attempt->created_at, true) }}
                            · <x-admin-secret>{{ toman($attempt->amount) }} تومان</x-admin-secret>
                            @if ($attempt->authority && ! str_starts_with($attempt->authority, 'PANEL-'))
                                · تراکنش <bdi dir="ltr">{{ $attempt->authority }}</bdi>
                            @endif
                        </small>
                        @if ($attempt->failure)
                            {{-- «علت» and not «پاسخ درگاه», because this line
                                 now also carries the failures where no gateway
                                 answered at all: a timeout, a refused
                                 credential, a shop with nothing connected. --}}
                            <small class="vp-adm-attempt-why">علت: <bdi dir="ltr">{{ $attempt->failure }}</bdi></small>
                        @endif
                    </li>
                @endforeach
            </ol>
        @endif

        <p class="vp-adm-address">
            {{ collect([$order->province, $order->city, $order->address])->filter()->implode('، ') }}
            @if ($order->postal_code)
                <br><small>کد پستی: <bdi dir="ltr">{{ $order->postal_code }}</bdi></small>
            @endif
        </p>

        @if ($order->note)
            <p class="vp-adm-empty"><b>یادداشت مشتری:</b> {{ $order->note }}</p>
        @endif
    </section>

    {{-- --- tracking and the shop's own note, §4 ------------------------- --}}
    <section class="vp-adm-card">
        <div class="vp-adm-card-head">
            <h2 class="vp-adm-card-title">رهگیری و یادداشت</h2>
        </div>

        <form method="post" action="{{ route('admin.order.annotate', $order) }}" class="vp-adm-form">
            @csrf

            <label for="vp-track">کد رهگیری مرسوله</label>
            <input id="vp-track" type="text" name="tracking_number" value="{{ old('tracking_number', $order->tracking_number) }}"
                   dir="ltr" maxlength="24" pattern="[0-9۰-۹A-Za-z]{1,24}" autocomplete="off" autocapitalize="characters"
                   title="کد رهگیری فقط عدد و حروف انگلیسی، حداکثر ۲۴ کاراکتر." placeholder="حداکثر ۲۴ کاراکتر">
            <small class="vp-adm-sub">عدد و حروف انگلیسی (مثل کد تیپاکس)، حداکثر ۲۴ کاراکتر؛ بیشتر از آن تایپ نمی‌شود.</small>
            @error('tracking_number')<p class="vp-adm-note is-bad">{{ $message }}</p>@enderror

            <label for="vp-note">یادداشت داخلی</label>
            <textarea id="vp-note" name="staff_note" rows="4" maxlength="2000"
                      placeholder="فقط کارکنان این را می‌بینند.">{{ old('staff_note', $order->staff_note) }}</textarea>

            <button type="submit" class="vp-adm-apply">ذخیره</button>
        </form>
    </section>

    {{-- --- «سفارش تستی»: out of every figure, never off the list -------- --}}
    <section class="vp-adm-card">
        <div class="vp-adm-card-head">
            <h2 class="vp-adm-card-title">سفارش تستی</h2>
            @if ($order->is_test)
                <span class="vp-adm-badge is-placed">تستی</span>
            @endif
        </div>

        <p class="vp-adm-sub">
            @if ($order->is_test)
                این سفارش در داشبورد، گزارش‌ها و قیف فروش شمرده نمی‌شود. در فهرست سفارش‌ها می‌ماند.
            @else
                اگر این خرید را خودتان برای امتحان سایت یا درگاه انجام داده‌اید، علامتش بزنید تا در داشبورد، گزارش‌ها و قیف فروش شمرده نشود. سفارش پاک نمی‌شود.
            @endif
        </p>

        <form method="post" action="{{ route('admin.order.test', $order) }}">
            @csrf
            <input type="hidden" name="is_test" value="{{ $order->is_test ? '0' : '1' }}">
            <button type="submit" class="vp-adm-out">{{ $order->is_test ? 'برداشتن علامت تستی' : 'علامت بزن: سفارش تستی' }}</button>
        </form>
    </section>

    {{-- --- the promise, §2 and §6 -------------------------------------- --}}
    <section class="vp-adm-card">
        <div class="vp-adm-card-head">
            <h2 class="vp-adm-card-title">زمان‌بندی</h2>
            @if ($overdue)
                <span class="vp-adm-badge is-cancelled">از مهلت گذشته</span>
            @elseif ($order->is_delayed)
                <span class="vp-adm-badge is-placed">تأخیر ثبت شده</span>
            @endif
        </div>

        @if (! $order->confirmed_at)
            {{-- §19: «No shipping/deadline date is hardcoded in UI.» There is
                 no date here to print because none has been calculated — the
                 clock starts at confirmation, and saying so is better than
                 showing a guess. --}}
            <p class="vp-adm-empty">این سفارش هنوز تأیید نشده، پس مهلتی برایش حساب نشده.</p>

            <form method="post" action="{{ route('admin.order.confirm', $order) }}">
                @csrf
                <button type="submit" class="vp-adm-apply">تأیید سفارش و حساب کردن تاریخ‌ها</button>
            </form>
        @else
            <ul class="vp-adm-list">
                <li><span>تأیید</span><b>{{ fa_date($order->confirmed_at) }}</b></li>
                <li>
                    <span>مهلت ارسال</span>
                    <b>{{ $order->estimated_ship_by ? fa_date($order->estimated_ship_by) : 'ندارد' }}</b>
                </li>
                @if ($order->actual_shipped_at)
                    <li><span>ارسال واقعی</span><b>{{ fa_date($order->actual_shipped_at, true) }}</b></li>
                @endif
                <li>
                    <span>تحویل تخمینی</span>
                    <b>
                        @if ($order->estimated_delivery_from && $order->estimated_delivery_to)
                            {{ fa_date($order->estimated_delivery_from) }} تا {{ fa_date($order->estimated_delivery_to) }}
                        @else
                            —
                        @endif
                    </b>
                </li>
                @if ($order->carrier)
                    <li><span>حمل با</span><b>{{ $order->carrier }}</b></li>
                @endif
                @if ($order->is_delayed && $order->delay_reason)
                    <li><span>علت تأخیر</span><b>{{ $order->delay_reason }}</b></li>
                @endif
            </ul>
        @endif
    </section>

    {{-- --- §7's Action A: the parcel has actually gone ------------------- --}}
    @if ($order->confirmed_at && ! $order->actual_shipped_at && in_array($order->status, [\App\Models\Order::PAID, \App\Models\Order::PLACED], true))
        <section class="vp-adm-card">
            <div class="vp-adm-card-head">
                <h2 class="vp-adm-card-title">ارسال کردم</h2>
            </div>

            <p class="vp-adm-empty">فقط بعد از اینکه بسته واقعاً تحویل پست شد.</p>

            @if ($order->shippingMethod)
                {{-- The choice the shopper made, said out loud here rather than
                     left implicit in the select below. A پس‌کرایه parcel has to
                     be handed to the carrier as پس‌کرایه — the shop took no
                     money for it — and getting that wrong means the shop pays
                     the postage and finds out at the end of the month. --}}
                <p class="vp-adm-note {{ $order->shippingMethod->isCollect() ? 'is-bad' : '' }}">
                    مشتری «{{ $order->shippingMethod->name }}» را انتخاب کرده —
                    @if ($order->shippingMethod->isCollect())
                        <b>پس‌کرایه</b>: هزینه ارسال از فروشگاه گرفته نشده و باید هنگام تحویل از مشتری گرفته شود.
                    @else
                        هزینه ارسال {{ $order->shippingLabel() }} در سفارش حساب شده است.
                    @endif
                </p>
            @endif

            <form class="vp-adm-form" method="post" action="{{ route('admin.order.ship', $order) }}">
                @csrf

                @if ($methods->isNotEmpty())
                    <label for="sh-method">روش ارسال</label>
                    <select id="sh-method" name="shipping_method_id">
                        @foreach ($methods as $method)
                            <option value="{{ $method->id }}" @selected($order->shipping_method_id === $method->id)>
                                {{ $method->name }}{{ $method->carrier ? ' — '.$method->carrier : '' }} ({{ $method->chargeLabel() }})
                            </option>
                        @endforeach
                    </select>
                @endif

                <label for="sh-carrier">شرکت حمل</label>
                <input id="sh-carrier" type="text" name="carrier" maxlength="80" value="{{ old('carrier', $order->carrier) }}">

                <label for="sh-track">کد رهگیری</label>
                <input id="sh-track" type="text" name="tracking_number" dir="ltr" maxlength="24" pattern="[0-9۰-۹A-Za-z]{1,24}" autocomplete="off" autocapitalize="characters" title="کد رهگیری فقط عدد و حروف انگلیسی، حداکثر ۲۴ کاراکتر." placeholder="حداکثر ۲۴ کاراکتر"
                       value="{{ old('tracking_number', $order->tracking_number) }}">

                <label for="sh-when">زمان تحویل به پست</label>
                <input id="sh-when" type="datetime-local" name="shipped_at"
                       value="{{ old('shipped_at', now()->format('Y-m-d\TH:i')) }}"
                       max="{{ now()->format('Y-m-d\TH:i') }}">

                <button type="submit" class="vp-adm-apply">ثبت ارسال</button>
            </form>
        </section>
    @endif

    {{-- --- the money arrived -------------------------------------------- --}}
    @if ($order->status === \App\Models\Order::PLACED)
        <section class="vp-adm-card">
            <div class="vp-adm-card-head">
                <h2 class="vp-adm-card-title">پول را گرفتم</h2>
            </div>

            <p class="vp-adm-empty">موجودی رزروشده فروخته می‌شود. برگشت‌پذیر نیست.</p>

            <form class="vp-adm-form" method="post" action="{{ route('admin.order.pay', $order) }}">
                @csrf

                <label for="pay-method">چطور پرداخت شد</label>
                <select id="pay-method" name="method">
                    @foreach (\App\Models\Order::methodLabels() as $value => $label)
                        <option value="{{ $value }}" @selected($order->payment_method === $value)>{{ $label }}</option>
                    @endforeach
                </select>

                <label for="pay-ref">شماره پیگیری یا مرجع (اختیاری)</label>
                <input id="pay-ref" type="text" name="reference" dir="ltr" maxlength="60" value="{{ old('reference') }}">

                <button type="submit" class="vp-adm-apply">ثبت پرداخت</button>
            </form>
        </section>
    @endif

    {{-- --- it reached the customer --------------------------------------- --}}
    @if ($order->status === \App\Models\Order::SHIPPED)
        <section class="vp-adm-card">
            <div class="vp-adm-card-head">
                <h2 class="vp-adm-card-title">به دستش رسید</h2>
            </div>

            <p class="vp-adm-empty">فقط بعد از اینکه بسته واقعاً به مشتری رسید.</p>

            <form class="vp-adm-form" method="post" action="{{ route('admin.order.deliver', $order) }}">
                @csrf

                <label for="del-when">زمان تحویل به مشتری</label>
                <input id="del-when" type="datetime-local" name="delivered_at"
                       value="{{ old('delivered_at', now()->format('Y-m-d\TH:i')) }}"
                       max="{{ now()->format('Y-m-d\TH:i') }}">

                <button type="submit" class="vp-adm-apply">ثبت تحویل</button>
            </form>
        </section>
    @endif

    {{-- --- the order is off ----------------------------------------------- --}}
    @if (in_array($order->status, [\App\Models\Order::PLACED, \App\Models\Order::PAID], true))
        <section class="vp-adm-card">
            <div class="vp-adm-card-head">
                <h2 class="vp-adm-card-title">لغو سفارش</h2>
            </div>

            {{-- An اسنپ‌پی order is cancelled at اسنپ‌پی first. This card used
                 to cancel it on this side only, and their certification
                 failed the shop for it — so for such an order it posts to the
                 call that tells them, through its confirmation screen. --}}
            <p class="vp-adm-empty">
                @if ($instalment)
                    اول به {{ $instalment->lenderName() }} اعلام می‌شود تا اقساط مشتری برداشته شود، بعد موجودی برمی‌گردد.
                    صفحهٔ بعد، قبل از ارسال، همه‌چیز را نشان می‌دهد. برگشت‌پذیر نیست.
                @elseif ($order->status === \App\Models\Order::PAID)
                    موجودی برمی‌گردد و پرداخت «برگشت‌خورده» ثبت می‌شود. برگشت‌پذیر نیست.
                @else
                    موجودی رزروشده به انبار برمی‌گردد. برگشت‌پذیر نیست.
                @endif
            </p>

            <form class="vp-adm-form" method="post"
                  action="{{ $instalment ? route('admin.order.instalments.cancel', $order) : route('admin.order.cancel', $order) }}"
                  onsubmit="return confirm('{{ $instalment
                      ? 'صفحهٔ بعد، قبل از لغو نزد '.$instalment->lenderName().'، همه‌چیز را نشان می‌دهد تا تأیید کنی.'
                      : 'این سفارش لغو می‌شود و موجودی رزروشده به انبار برمی‌گردد. برگشت‌پذیر نیست.' }}')">
                @csrf

                {{-- Required, and it is the only part of a cancellation nobody
                     can reconstruct later: the stock movement and the hour are
                     both written down, the reason is only in somebody's head. --}}
                <label for="cancel-why">علت لغو</label>
                <input id="cancel-why" type="text" name="reason" maxlength="200"
                       placeholder="مثلاً مشتری منصرف شد" value="{{ old('reason') }}" required>

                <button type="submit" class="vp-adm-danger">لغو سفارش</button>
            </form>
        </section>
    @endif

    {{-- --- مرجوعی, for an instalment order ----------------------------- --}}

    {{-- **The first return anywhere in this application**, and only for an
         order paid through اسنپ‌پی — see ReturnsController for why it is not
         offered on a card order.

         Two separate irreversible things live in this card, and **neither
         happens on the press**: both post to a screen that prints what is
         about to be sent — which lines, and what the customer will owe
         afterwards — and only its own button reaches SnappPay. That is their
         «تأیید دو مرحله‌ای», and it is two *posts* rather than two dialogs
         because a `confirm()` does nothing at all on a browser with
         JavaScript off. The dialog stays on top of it, saying that a review
         comes next, so the press is never a surprise.

         The other rule of theirs on this card is the thirty seconds between
         updates. `ReturnsController` is what enforces it; the line below is so
         that nobody finds out by filling the form in. --}}
    @if ($instalment && $order->status !== \App\Models\Order::CANCELLED)
        <section class="vp-adm-card vp-adm-span-2">
            <div class="vp-adm-card-head">
                <h2 class="vp-adm-card-title">مرجوعی اقساطی</h2>
                <span class="vp-adm-card-more">{{ $instalment->lenderName() }} · <bdi dir="ltr">{{ $instalment->authority }}</bdi></span>
            </div>

            <p class="vp-adm-empty">
                هرچه اینجا مرجوع شود، به انبار برمی‌گردد و همان لحظه به {{ $instalment->lenderName() }} هم اعلام می‌شود
                تا اقساط مشتری کم شود. تخفیف — اگر کد تخفیف خورده باشد — به‌نسبت کم می‌شود.
                برگشت‌پذیر نیست.
            </p>

            {{-- ترب‌پی will not update an order that carried a discount code,
                 so its return form would only ever be refused; said here. --}}
            @if ($instalmentRefusesUpdate)
                <p class="vp-adm-note is-bad">{{ $instalmentRefusesUpdate }}</p>
            @endif

            @if ($instalmentWait > 0)
                <p class="vp-adm-note is-bad">
                    {{ $instalment->lenderName() }} بین هر دو به‌روزرسانی ۳۰ ثانیه فاصله می‌خواهد.
                    {{ fa_number($instalmentWait) }} ثانیه دیگر صفحه را تازه کن.
                </p>
            @endif

            <form class="vp-adm-form" method="post" action="{{ route('admin.order.return', $order) }}"
                  onsubmit="return confirm('صفحهٔ بعد، قبل از ارسال به {{ $instalment->lenderName() }}، دقیقاً همین را نشان می‌دهد تا تأیید کنی.')">
                @csrf

                <table class="vp-admin-table">
                    <thead><tr><th>کالا</th><th>سایز</th><th>باقی‌مانده</th><th>چندتا برگشت؟</th></tr></thead>
                    <tbody>
                    @foreach ($order->items as $item)
                        <tr>
                            <td>{{ $item->titleWithColour() }}</td>
                            <td>{{ $item->size_value }}</td>
                            <td>{{ fa_number($item->remaining()) }}</td>
                            <td>
                                @if ($item->vendor_id !== null)
                                    <small>فروشندهٔ دیگر — فقط لغو کامل</small>
                                @elseif ($item->remaining() > 0)
                                    <input type="number" name="lines[{{ $item->id }}]" value="0"
                                           min="0" max="{{ $item->remaining() }}" step="1">
                                @else
                                    <small>چیزی نمانده</small>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>

                <label for="return-why">علت مرجوعی</label>
                <input id="return-why" type="text" name="reason" maxlength="200"
                       placeholder="مثلاً سایز بزرگ بود" value="{{ old('reason') }}" required>

                <button type="submit" class="vp-adm-danger" @disabled($instalmentWait > 0 || $instalmentRefusesUpdate)>ادامه به تأیید مرجوعی</button>
            </form>

            {{-- The whole basket back. A separate form because it is a
                 different call to SnappPay — after a settle, `cancel` is the
                 only thing that reverses a purchase — and because mixing it
                 into the one above would put «everything» one mistyped number
                 away from «one». Only once the parcel has left: before that
                 the «لغو سفارش» card is this same call, and two cancel buttons
                 on one screen is a question nobody should have to answer. --}}
            @if (! in_array($order->status, [\App\Models\Order::PLACED, \App\Models\Order::PAID], true))
            <form class="vp-adm-form" method="post" action="{{ route('admin.order.instalments.cancel', $order) }}"
                  onsubmit="return confirm('صفحهٔ بعد، قبل از لغو نزد {{ $instalment->lenderName() }}، همه‌چیز را نشان می‌دهد تا تأیید کنی.')">
                @csrf

                <label for="instalment-cancel-why">علت لغو کامل</label>
                <input id="instalment-cancel-why" type="text" name="reason" maxlength="200"
                       placeholder="مثلاً مشتری کل سفارش را پس فرستاد" required>

                <button type="submit" class="vp-adm-danger">ادامه به تأیید لغو کامل</button>
            </form>
            @endif
        </section>
    @endif

    {{-- **Cancelled here, never told there.** What the ordinary cancel did to
         an اسنپ‌پی order before it learned to hand over: the shop's side is
         done and the shopper's instalments are still running. The one thing
         left is their `cancel`, and this is where it is sent from.
         ReturnsController asks their `status` first, so an order that was in
         fact cancelled there is recorded rather than cancelled twice. --}}
    @if ($instalment && $instalment->gateway_cancelled_at === null && $order->status === \App\Models\Order::CANCELLED)
        <section class="vp-adm-card vp-adm-span-2">
            <div class="vp-adm-card-head">
                <h2 class="vp-adm-card-title">لغو به {{ $instalment->lenderName() }} اعلام نشده</h2>
                <span class="vp-adm-card-more">{{ $instalment->lenderName() }} · <bdi dir="ltr">{{ $instalment->authority }}</bdi></span>
            </div>

            <p class="vp-adm-note is-bad">
                این سفارش در فروشگاه لغو شده، ولی ثبت نشده که {{ $instalment->lenderName() }} هم از لغوش باخبر شده باشد —
                یعنی ممکن است اقساط مشتری هنوز برقرار باشد.
            </p>

            <form class="vp-adm-form" method="post" action="{{ route('admin.order.instalments.cancel', $order) }}"
                  onsubmit="return confirm('صفحهٔ بعد، قبل از لغو نزد {{ $instalment->lenderName() }}، همه‌چیز را نشان می‌دهد تا تأیید کنی.')">
                @csrf

                <label for="lender-cancel-why">علت لغو</label>
                <input id="lender-cancel-why" type="text" name="reason" maxlength="200"
                       placeholder="مثلاً مشتری منصرف شد" required>

                <button type="submit" class="vp-adm-danger">ادامه به اعلام لغو به {{ $instalment->lenderName() }}</button>
            </form>
        </section>
    @endif

    {{-- --- how an instalment purchase is repaid -------------------------- --}}

    {{-- «اگ قسطیه تاریخ سر رسید قسطاش چ زمانیه و پیش پرداخت چقد داده».
         Nothing the lender sends this shop carries the schedule, so it is
         typed here — off their panel, or off the agreement at the counter —
         and the printed invoice shows it exactly as typed. Drawn open on an
         اسنپ‌پی order or one that already has a plan; folded on any other,
         where it is only there for an instalment agreed in person. --}}
    @php
        $plan = $order->instalmentPlan();
        $planRows = collect($plan['instalments'] ?? [])
            ->map(fn ($row) => ['due' => $row['due'], 'amount' => (string) intdiv($row['amount'], 10)])
            ->all();
        $planRows = old('instalments', $planRows);
        $planRows = array_values($planRows) + array_fill(0, max(4, count($planRows) + 2), ['due' => '', 'amount' => '']);
    @endphp
    @if ($order->status !== \App\Models\Order::CANCELLED)
        <section class="vp-adm-card vp-adm-span-2">
            <details class="vp-adm-plan" @if ($instalment || $plan) open @endif>
                <summary class="vp-adm-card-head">
                    <h2 class="vp-adm-card-title">برنامهٔ اقساط</h2>
                    <span class="vp-adm-card-more">
                        {{ $plan ? fa_number(count($plan['instalments'])).' قسط ثبت شده' : ($instalment ? 'ثبت نشده' : 'فقط برای خرید اقساطی') }}
                    </span>
                </summary>

                <p class="vp-adm-empty">
                    پیش‌پرداخت و تاریخ سررسید هر قسط را همان‌طور که در پنل درگاه اقساطی یا قرارداد آمده بنویس
                    (مبلغ به تومان). روی فاکتور چاپی همین‌ها چاپ می‌شود. همهٔ خانه‌ها را خالی کنی، برنامه برداشته می‌شود.
                </p>

                <form class="vp-adm-form" method="post" action="{{ route('admin.order.plan', $order) }}">
                    @csrf

                    <label for="plan-down">پیش‌پرداخت (تومان)</label>
                    <input id="plan-down" type="text" name="down_payment" inputmode="numeric" maxlength="30"
                           value="{{ old('down_payment', $plan ? intdiv($plan['down_payment'], 10) : '') }}">

                    <table class="vp-admin-table">
                        <thead><tr><th>قسط</th><th>تاریخ سررسید</th><th>مبلغ (تومان)</th></tr></thead>
                        <tbody>
                        @foreach ($planRows as $i => $row)
                            <tr>
                                <td>{{ fa_number($i + 1) }}</td>
                                <td><input type="date" name="instalments[{{ $i }}][due]" value="{{ $row['due'] ?? '' }}" aria-label="تاریخ سررسید قسط {{ $i + 1 }}"></td>
                                <td><input type="text" name="instalments[{{ $i }}][amount]" value="{{ $row['amount'] ?? '' }}" inputmode="numeric" maxlength="30" aria-label="مبلغ قسط {{ $i + 1 }}"></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>

                    <button type="submit" class="vp-adm-apply">ثبت برنامهٔ اقساط</button>
                </form>
            </details>
        </section>
    @endif

    {{-- --- §7's Action B: the deadline moves, the lifecycle does not ----- --}}
    @if ($order->confirmed_at && ! $order->actual_shipped_at && $delaysEnabled)
        <section class="vp-adm-card">
            <div class="vp-adm-card-head">
                <h2 class="vp-adm-card-title">ثبت تأخیر</h2>
            </div>

            <p class="vp-adm-empty">مهلت ارسال و بازه تحویل جابه‌جا می‌شوند؛ وضعیت سفارش عوض نمی‌شود.</p>

            <form class="vp-adm-form" method="post" action="{{ route('admin.order.delay', $order) }}">
                @csrf

                <label for="dl-days">چند روز کاری (حداکثر {{ fa_number($maxDelay) }})</label>
                <input id="dl-days" type="number" name="days" min="1" max="{{ $maxDelay }}" value="1" required>

                <label for="dl-reason">علت</label>
                <input id="dl-reason" type="text" name="reason" maxlength="200" placeholder="مثلاً کالا از انبار نرسید">

                <button type="submit" class="vp-adm-apply">ثبت تأخیر</button>
            </form>
        </section>
    @endif

    {{-- --- the timeline, §4 -------------------------------------------- --}}
    <section class="vp-adm-card vp-adm-span-3">
        <div class="vp-adm-card-head">
            <h2 class="vp-adm-card-title">تاریخچه</h2>
            <span class="vp-adm-card-more">از دفتر ممیزی</span>
        </div>

        @if ($trail->isEmpty())
            <p class="vp-adm-empty">هنوز تغییری برای این سفارش ثبت نشده.</p>
        @else
            <ol class="vp-adm-trail">
                @foreach ($trail as $entry)
                    <li>
                        <span class="vp-adm-trail-when">{{ fa_date($entry->created_at, true) }}</span>
                        <span class="vp-adm-trail-what">
                            <b>{{ $entry->action }}</b>
                            @if ($entry->actor)
                                — {{ $entry->actor->name }}
                            @endif
                            @php
                                $before = $entry->old_values['status'] ?? null;
                                $after = $entry->new_values['status'] ?? null;
                            @endphp
                            @if ($after && $before !== $after)
                                <br><small>{{ $labels[$before] ?? $before ?? 'خالی' }} ← {{ $labels[$after] ?? $after }}</small>
                            @endif
                        </span>
                    </li>
                @endforeach
            </ol>
        @endif
    </section>
</div>

{{-- --- where this order has got to, §21 -------------------------------- --}}
{{--
    What used to be here was a row of bare status buttons under the sentence
    «از «ثبت شد» می‌توان رفت به:» — the state machine described to somebody who
    does not think in state machines. It also sat beside «ارسال کردم», which is
    written the other way round, as a job the shop does, so one screen spoke two
    languages about the same order.

    Every move it offered is now a card above, named for what happened in the
    shop and carrying what that event needs: «پول را گرفتم» writes a payment,
    «لغو سفارش» writes the reason, «به دستش رسید» records the hour. What is left
    here is the one thing that row said which nothing else does — that an order
    has arrived somewhere final and there is nothing more to do to it.
--}}
@if ($moves === [])
    <div class="vp-adm-actions">
        <span class="vp-adm-actions-say">این سفارش «{{ $order->statusLabel() }}» است و کار دیگری روی آن نمانده.</span>
    </div>
@endif
@endsection
