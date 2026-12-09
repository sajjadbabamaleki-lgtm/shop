@extends('layouts.storefront')

@section('title', 'خرید قسطی کفش و کتونی با اسنپ‌پی و ترب‌پی')
@section('description', 'خرید قسطی کفش، کتونی، بوت و صندل زنانه از ویکی پلاس با اسنپ‌پی و ترب‌پی؛ بدون تفاوت قیمت با خرید نقدی و با ارسال به سراسر ایران.')

{{--
    «خرید قسطی» — the page for people who search for it.

    Both lenders are live at checkout (confirmed by the shop, 2026-12-09), and
    until now their names appeared only on an order's own page, which no search
    engine sees. Nothing here states a number about the instalments: SnappPay
    forbids computing them and both gateways print their own terms on the
    button. Every other claim is the application's — one price for cash and
    instalments (a condition SnappPay set), an unpaid order held an hour
    (ExpireUnpaidOrders::MINUTES), a return reducing what is owed.
    Built from the content pages' own classes; no new class.
--}}

@section('meta')
@if ($vpFaq = \App\Support\Seo\PageFacts::faq(view('partials.installment-faq')->render()))
<script type="application/ld+json">
{!! json_encode($vpFaq, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}
</script>
@endif
@endsection

@section('content')
<section class="vp-shop-section">
    <div class="container th-container">
        <div class="vp-shop-panel vp-doc">

            <h1 class="vp-shop-title">خرید قسطی کفش و کتونی با اسنپ‌پی و ترب‌پی</h1>

            <p class="vp-doc-lead">
                همهٔ کفش‌ها، کتونی‌ها، بوت‌ها و صندل‌های ویکی پلاس را می‌توانید
                قسطی بخرید؛ با اسنپ‌پی یا ترب‌پی، و با همان قیمتی که نقدی
                می‌پردازید.
            </p>

            <h2>خرید قسطی در ویکی پلاس چطور انجام می‌شود؟</h2>
            <ol class="vp-doc-steps">
                <li>کفش و سایزتان را انتخاب کنید و به سبد خرید اضافه کنید.</li>
                <li>نشانی و روش ارسال را وارد کنید و سفارش را ثبت کنید.</li>
                <li>در صفحهٔ سفارش، کنار پرداخت با کارت، دکمهٔ اسنپ‌پی و ترب‌پی را می‌بینید؛ روی هر دکمه شرایط اقساط همان درگاه نوشته شده است.</li>
                <li>درگاه را انتخاب کنید، با شمارهٔ موبایلتان وارد شوید و خرید را تأیید کنید.</li>
                <li>پس از تأیید، سفارش شما آماده و ارسال می‌شود.</li>
            </ol>

            <h2>چرا قسطی از ویکی پلاس بخرم؟</h2>
            <ul class="vp-doc-list">
                <li>قیمت هر کفش در خرید قسطی و نقدی یکی است.</li>
                <li>کد تخفیف در خرید قسطی هم اعمال می‌شود.</li>
                <li>دو درگاه قسطی دارید و هر کدام را که حسابش را دارید انتخاب می‌کنید.</li>
                <li>ارسال به همهٔ شهرهای ایران، مثل خرید نقدی.</li>
            </ul>

            <h2>پرسش‌های پرتکرار خرید قسطی</h2>
            <div class="vp-faq">
                @include('partials.installment-faq')
            </div>

            <p class="vp-doc-note">
                از
                <a href="{{ storefront_route('shop') }}">فهرست فروشگاه</a>
                کفشتان را انتخاب کنید؛ برای انتخاب سایز
                <a href="{{ storefront_route('size-guide') }}">راهنمای سایز</a>
                را ببینید.
            </p>

        </div>
    </div>
</section>
@endsection
