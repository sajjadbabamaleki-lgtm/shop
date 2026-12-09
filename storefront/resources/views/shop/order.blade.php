@extends('layouts.storefront')

@section('title', 'سفارش')
@section('robots', 'noindex,follow')

{{--
    One order, as its customer reads it.

    Everything on this page comes off the order's own rows, not the catalogue.
    A product renamed or repriced next month must not change what this says
    happened today.
--}}

@section('content')
<section class="vp-shop-section">
    <div class="container th-container">
        <div class="vp-shop-panel">

            <div class="vp-shop-head">
                <div class="vp-shop-heading">
                    <h1 class="vp-shop-title">سفارش {{ $order->number }}</h1>
                    <p class="vp-shop-count">{{ $order->statusLabel() }} — {{ fa_date($order->placed_at) }}</p>
                </div>
                <a class="vp-cart-keep" href="{{ storefront_route('shop') }}">ادامه خرید</a>
            </div>

            @if (session('status'))
                <p class="vp-note is-good">{{ session('status') }}</p>
            @endif

            {{-- A gateway's refusal is printed beside the pay buttons below,
                 not here: on a phone this is a screen above them, so a refused
                 payment looked like a button that did nothing. --}}
            @php
                $payButtonsDrawn = ! $order->reservationLapsed()
                    && $order->status === \App\Models\Order::PLACED
                    && $gateways !== [];
            @endphp
            @foreach ($errors->getBag('default')->messages() as $field => $messages)
                @continue($field === 'payment' && $payButtonsDrawn)
                @foreach ($messages as $error)
                    <p class="vp-note is-bad">{{ $error }}</p>
                @endforeach
            @endforeach

            {{-- Where the parcel is. «ببینه الان ما در حال آماده‌سازی هستیم،
                 در حال ارسالیم، کد رهگیری» — four steps read off the order's
                 own status, with the delivery method and the tracking number
                 under them once the parcel has gone. Not drawn for an order
                 that was cancelled or never paid: there is no parcel. --}}
            @php
                $steps = [
                    \App\Models\Order::PLACED => 'ثبت سفارش',
                    \App\Models\Order::PAID => 'در حال آماده‌سازی',
                    \App\Models\Order::SHIPPED => 'ارسال شد',
                    \App\Models\Order::DELIVERED => 'تحویل شد',
                ];
                $reached = array_search($order->status, array_keys($steps), true);
            @endphp
            @if ($reached !== false && ! $order->reservationLapsed() && $order->status !== \App\Models\Order::PLACED)
                <ol class="vp-trail" aria-label="وضعیت ارسال">
                    @foreach (array_values($steps) as $i => $label)
                        <li class="{{ $i < $reached ? 'is-done' : ($i === $reached ? 'is-now' : '') }}">{{ $label }}</li>
                    @endforeach
                </ol>
                @if ($order->shippingMethod || $order->tracking_number)
                    <p class="vp-trail-facts">
                        @if ($order->shippingMethod)
                            <span>روش ارسال: <b>{{ $order->shippingMethod->name }}</b></span>
                        @endif
                        @if ($order->tracking_number)
                            <span>کد رهگیری: <b><bdi dir="ltr">{{ $order->tracking_number }}</bdi></b></span>
                        @endif
                    </p>
                @endif
            @endif

            {{-- «زمانی که مشتری سفارش میده بهش گفته بشه اگر حساب کاربری تشکیل
                 بده میتونه ارسالش رو از طریق ما ببینه». Said to anybody not
                 signed in to an account — which is every checkout, since
                 checkout asks for no password. The account is made on the
                 same number, so this order is already in it. --}}
            @unless (auth('customer')->user()?->password)
                <div class="vp-note vp-join">
                    <p>با ساختن حساب کاربری روی همین شماره، مراحل سفارشت را همیشه می‌بینی: کی آماده‌سازی می‌شود، کی ارسال می‌شود، کد رهگیری‌اش و اینکه کی به دستت می‌رسد.</p>
                    <a class="vp-join-go" href="{{ storefront_route('account.enter') }}">ساخت حساب کاربری</a>
                </div>
            @endunless

            {{-- What the shop is actually waiting for.

                 **The shop no longer offers paying at the door**, at the
                 client's instruction — «پرداخت در محل از وبسایت حذف بشه» — so
                 the second sentence is not an alternative arrangement any
                 more. It is what a shopper sees if the shop has no gateway
                 configured, which on a card-only shop is a fault rather than a
                 choice: it says so and points at the telephone, instead of
                 inviting somebody to pay a courier the shop is not expecting.
                 `Order::methodLabels()` keeps «پرداخت در محل» for the panel,
                 because orders that really were paid that way still exist. --}}
            @if ($order->reservationLapsed())
                {{-- Fifteen minutes passed with nothing paid, so the shoes went
                     back on the shop. The order is kept — the shop still sees
                     it — but it cannot be paid for: what it named may have
                     been sold since. --}}
                <p class="vp-note is-bad">مهلت یک‌ساعته پرداخت این سفارش تمام شد و کالاها به فروشگاه برگشتند. اگر هنوز می‌خواهی‌شان، دوباره به سبد اضافه کن و سفارش بده.</p>
            @elseif ($order->status === \App\Models\Order::PLACED)
                {{-- **The list, not a flag.** It is empty for both of the
                     reasons the sentence below covers: a shop with no gateway
                     connected at all, and an order no connected gateway will
                     take — an instalment provider lends between a floor and a
                     ceiling, and a basket outside it has nowhere to go. Both
                     end in the same place for the shopper, which is the
                     telephone. --}}
                @if ($gateways !== [])
                    <p class="vp-note">سفارشت ثبت شد و کالاها برایت کنار گذاشته شده. برای نهایی شدن، مبلغ را پرداخت کن.</p>

                    @error('payment')
                        <p class="vp-note is-bad" id="vp-pay-refused">{{ $message }}</p>
                        <script>document.getElementById('vp-pay-refused').scrollIntoView({ block: 'center' });</script>
                    @enderror

                    {{-- One form per gateway the shop can take this order
                         through, in the order `Gateways` offers them: the card
                         first, the instalments after it.

                         **A gateway with a presentation of its own gets its
                         own partial**, and one that has not brings the site's
                         gold button. اسنپ‌پی is the first of the former: their
                         contract obliges the shop to show their method to
                         their guideline («پذیرنده موظف است … درگاه پرداخت را
                         بر اساس طرح‌های پیشنهادی اسنپ‌پی نمایش دهد»), which is
                         a logo and two lines of their words rather than
                         anything this site would draw. Naming the file after
                         the driver keeps that out of this page: the third
                         gateway either has a guideline and a partial, or it
                         does not and falls through to the default. --}}
                    @foreach ($gateways as $gateway)
                        @includeFirst(
                            ['shop.pay.'.$gateway->name(), 'shop.pay.default'],
                            ['gateway' => $gateway, 'order' => $order, 'first' => $loop->first]
                        )
                    @endforeach

                    {{-- «اگه فیلترشکنش روشنه خاموش کنه تا در مراحل ثبت سفارش و
                         پرداخت اختلال ایجاد نشه» — said about this page, which
                         is the last one the shopper sees before the bank's.

                         **Here rather than at checkout**, because this is the
                         step that leaves the site: an Iranian card gateway is
                         reached from inside Iran, and a shopper whose VPN is on
                         meets either a page that will not open or a payment
                         that dies half way — and the half-way one is the
                         expensive kind, because their money has moved and the
                         order has not.

                         A `<dialog>` rather than the shop's own `<details>`
                         sheets: those are phone-only and they are filters,
                         which a person opens. This one has to arrive by itself,
                         at every width, and take the keyboard with it — which
                         `showModal()` does and nothing else here does. With no
                         script it simply never opens: the page and its pay
                         button behave exactly as they did before, which is the
                         right way for an advisory to fail. --}}
                    <dialog class="vp-vpn" id="vp-vpn" aria-labelledby="vp-vpn-title">
                        <h2 class="vp-vpn-title" id="vp-vpn-title">قبل از پرداخت</h2>
                        <p class="vp-vpn-say">
                            اگر فیلترشکن (VPN) روشن است، خاموشش کن و بعد پرداخت را بزن.
                            درگاه بانکی با فیلترشکن ممکن است باز نشود یا وسط کار قطع شود.
                        </p>
                        <form method="dialog">
                            <button class="vp-filter-apply vp-cart-go vp-vpn-ok" autofocus>متوجه شدم</button>
                        </form>
                    </dialog>

                    <script>
                        // Next to the dialog rather than in the shared script
                        // file: that one is generated from the static page and
                        // runs at the foot of the document, and this has to be
                        // armed the moment the element exists.
                        //
                        // **Once per browser, not once per page.** It opened on
                        // every visit to an order page, so a shopper who came
                        // back to pay, or retried a payment, was told the same
                        // thing every time, VPN or not: «فقط یک بار به کاربر
                        // نشون داده بشه نه بیشتر … خیلی رو مخه». The mark is
                        // written when it is shown, not on «متوجه شدم», because
                        // Escape closes a modal too and once means once.
                        // Storage that throws (a private window) just means
                        // the dialog shows; that is the safe way to fail.
                        (function () {
                            var box = document.getElementById('vp-vpn');
                            var KEY = 'vp-vpn-seen';
                            var seen = false;

                            try { seen = localStorage.getItem(KEY) === '1'; } catch (e) {}

                            if (seen || !box || typeof box.showModal !== 'function') {
                                return;
                            }

                            box.showModal();

                            try { localStorage.setItem(KEY, '1'); } catch (e) {}
                        }());
                    </script>
                @else
                    <p class="vp-note">سفارشت ثبت شد و کالاها برایت کنار گذاشته شده. پرداخت اینترنتی همین حالا در دسترس نیست؛ برای هماهنگی پرداخت با پشتیبانی تماس بگیر.</p>
                @endif
            @endif

            {{-- The receipt, once there is one. The reference number is what a
                 customer quotes on the telephone, so it is on their own page
                 rather than only in the panel. --}}
            @if ($receipt)
                <p class="vp-note is-good">
                    پرداخت شد — شماره پیگیری <bdi dir="ltr">{{ $receipt->ref_id }}</bdi>
                    @if ($receipt->card_pan)
                        · کارت <bdi dir="ltr">{{ $receipt->card_pan }}</bdi>
                    @endif

                    {{-- **The transaction id, shown to the shopper on
                         purpose.** اسنپ‌پی ask for it — «پس از پرداخت موفق لازم
                         هست که شماره تراکنش آیدی (مشترک و یونیک بین پذیرنده و
                         اسنپ‌پی) به کاربر نمایش داده شود» — and the reason is
                         plain: it is the only number this shop, the shopper
                         and their lender all hold, so it is what any of the
                         three can start a question with. The panel prints the
                         same one and can be searched by it. --}}
                    @if (in_array($receipt->gateway, \App\Models\Payment::INSTALMENT_GATEWAYS, true))
                        · شمارهٔ تراکنش <bdi dir="ltr">{{ $receipt->authority }}</bdi>
                    @endif
                </p>
            @endif

            <div class="vp-cart">
                <div class="vp-cart-lines">
                    @foreach ($order->items as $item)
                        <div class="vp-cart-line">
                            <div class="vp-cart-what">
                                <span class="vp-cart-name">{{ $item->product_title }}</span>
                                <span class="vp-cart-meta">سایز {{ fa_number((int) $item->size_value) }} — کد {{ $item->sku }}</span>
                                {{-- پیامک نظرسنجی لینک ندارد (اینماد ستاره‌دار
                                     نداریم)، پس خریدار را به همین‌جا می‌فرستد. --}}
                                @if ($order->status === \App\Models\Order::DELIVERED
                                    && ($reviewed = $item->variant?->product)
                                    && $reviewed->status === 'active')
                                    <a class="vp-cart-keep" href="{{ storefront_route('product', $reviewed) }}#vp-pdp-talk">نظر بدهید</a>
                                @endif
                            </div>
                            <div class="vp-cart-qty-static">{{ fa_number($item->quantity) }} عدد</div>
                            <div class="vp-cart-money"><strong>{{ toman($item->line_total) }} <span>تومان</span></strong></div>
                        </div>
                    @endforeach
                </div>

                <aside class="vp-cart-sum">
                    <h2 class="vp-filter-title">جمع سفارش</h2>
                    <div class="vp-cart-row"><span>جمع کالاها</span><span>{{ toman($order->subtotal) }}</span></div>
                    @if ($order->discount_total > 0)
                        <div class="vp-cart-row"><span>تخفیف</span><span>− {{ toman($order->discount_total) }}</span></div>
                    @endif
                    @if ($order->shippingMethod)
                        <div class="vp-cart-row"><span>روش ارسال</span><span>{{ $order->shippingMethod->name }}</span></div>
                    @endif
                    <div class="vp-cart-row"><span>هزینه ارسال</span><span>{{ $order->shippingLabel() }}</span></div>
                    <div class="vp-cart-row is-total"><span>قابل پرداخت</span><span>{{ toman($order->grand_total) }} تومان</span></div>

                    <h2 class="vp-filter-title vp-order-to">تحویل به</h2>
                    <p class="vp-order-address">
                        {{ $order->contact_name }}<br>
                        {{ $order->contact_phone }}<br>
                        @if ($order->province || $order->city){{ $order->province }} {{ $order->city }}<br>@endif
                        {{ $order->address }}
                        @if ($order->postal_code)<br>کد پستی {{ $order->postal_code }}@endif
                    </p>

                    @if ($order->isCancellable())
                        <form method="post" action="{{ storefront_route('order.cancel', $order) }}">
                            @csrf
                            <button type="submit" class="vp-order-cancel">لغو سفارش</button>
                        </form>
                    @endif
                </aside>
            </div>
        </div>
    </div>
</section>
@endsection
