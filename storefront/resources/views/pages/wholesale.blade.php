@extends('layouts.storefront')

@section('title', 'خرید عمده کفش زنانه؛ کتونی، بوت و صندل')
@section('description', 'خرید عمده کفش زنانه از ویکی پلاس برای بوتیک‌ها و فروشندگان اینترنتی: کتونی و ونس، بوت و نیم‌بوت، صندل و کفش مجلسی، با مراجعهٔ حضوری عمده در تهران و ارسال به سراسر ایران.')

{{--
    «فروش عمده».

    The front page's trust row has said «خرید تکی و عمده / امکان سفارش عمده»
    since the template was dressed, and the footer's strap line says it on
    every page. There was no page behind either — no price, no minimum, no
    form. The shop was making an offer everywhere and had no way of hearing
    the answer.

    **No price list, and that is not an omission to fix in the view.** There is
    no wholesale tier in the catalogue — no column, no second offer, nothing —
    so any number printed here would be one nobody decided. What the page can
    honestly do is take the enquiry and say a person will telephone, which is
    what the shop does anyway.

    The form writes an `enquiries` row and that row *is* the delivery: there is
    no mail provider. /admin/enquiries is where it is read.
--}}

@section('meta')
@if ($vpFaq = \App\Support\Seo\PageFacts::faq(view('partials.wholesale-faq')->render()))
<script type="application/ld+json">
{!! json_encode($vpFaq, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}
</script>
@endif
@endsection

@section('content')
<section class="vp-shop-section">
    <div class="container th-container">
        <div class="vp-shop-panel vp-doc">

            <h1 class="vp-shop-title">خرید عمده کفش زنانه</h1>

            @if (session('sent'))
                <p class="vp-note is-good">
                    درخواستت ثبت شد. همکاران ما با همان شماره‌ای که نوشتی تماس
                    می‌گیرند.
                </p>
            @endif

            <p class="vp-doc-lead">
                اگر بوتیک، فروشگاه یا فروش اینترنتی دارید، می‌توانید کیف و کفش
                را از ویکی پلاس عمده بخرید. بگویید چه می‌خواهید و چند تا؛ ما
                تماس می‌گیریم و قیمت و زمان تحویل را می‌گوییم.
            </p>

            <h2>چه چیزهایی را عمده می‌فروشیم</h2>
            <ul class="vp-doc-list">
                <li><a href="{{ storefront_route('category', 'sneaker') }}">کتونی و ونس زنانه</a>؛ جردن وان، سامبا، نیوبالانس، ال استار و ونس‌های دوبند</li>
                <li><a href="{{ storefront_route('category', 'boot') }}">بوت، نیم‌بوت و چکمهٔ زنانه</a></li>
                <li><a href="{{ storefront_route('category', 'sandal') }}">صندل و اسلیپر</a></li>
                <li><a href="{{ storefront_route('category', 'majlesi') }}">کفش و صندل مجلسی</a></li>
                <li><a href="{{ storefront_route('category', 'college') }}">کالج زنانه</a></li>
            </ul>

            <h2>چطور کار می‌کند</h2>
            <ol class="vp-doc-steps">
                <li>فرم پایین را پر کنید و بنویسید چه مدل‌هایی و چه تعدادی می‌خواهید.</li>
                <li>همکاران ما تماس می‌گیرند و قیمت عمده و موجودی سایزها را می‌گویند.</li>
                <li>سفارش را هماهنگ می‌کنیم و برای شما ارسال می‌شود.</li>
            </ol>

            <p class="vp-doc-note">
                قیمت عمده روی سایت نوشته نمی‌شود، چون به مدل، تعداد و موجودی
                همان زمان بستگی دارد. عددی که در تماس گفته می‌شود همان عددی است
                که فاکتور می‌شود.
            </p>

            {{-- A plain paragraph and not a second `.vp-doc-note`.

                 It was one, and the page then had two gold slabs back to
                 back — «دیزاین این صفحه چرا اینقد تخمیه» was photographed
                 with both of them filling the middle of the screen. The tint
                 is the page's way of saying "this one is an aside"; two of
                 them in a row says it about nothing. The emphasis the client
                 asked for — «تاکید بشه» — is the <strong>, which survives. --}}
            <p>
                <strong>مراجعهٔ حضوری تنها برای خرید عمده انجام می‌شود</strong>
                و برای خرید تکی امکان مراجعهٔ حضوری وجود ندارد. زمان مراجعه در
                همان تماس هماهنگ می‌شود.
            </p>

            {{-- «در قسمت فروش عمده حتماً شماره تلفن آقا محمدرضا ذکر بشه».

                 Before the form and not after it: somebody buying in bulk
                 wants to talk to a person, and making them fill in a form to
                 find that out is the long way round. Both come from
                 `storefront.contact` so the number cannot drift from the one
                 the footer and «تماس با ما» print. --}}
            <h2>تماس مستقیم برای خرید عمده</h2>
            <p>
                برای هماهنگی خرید عمده می‌توانید مستقیماً با
                <strong>{{ config('storefront.contact.wholesale_name') }}</strong>
                تماس بگیرید:
                <a href="{{ config('storefront.contact.wholesale_phone_href') }}">{{ config('storefront.contact.wholesale_phone') }}</a>
            </p>

            <h2>درخواست قیمت عمده</h2>

            @foreach ($errors->all() as $error)
                <p class="vp-note is-bad">{{ $error }}</p>
            @endforeach

            @include('pages.enquiry-form', [
                'action' => storefront_route('wholesale.send'),
                'organisationLabel' => 'نام فروشگاه یا کسب‌وکار (اختیاری)',
                'messageLabel' => 'چه مدل‌هایی و چه تعدادی می‌خواهید؟',
                'submit' => 'ارسال درخواست',
            ])

            <p>
                عجله دارید؟ همین را در واتساپ
                <a href="{{ config('storefront.contact.whatsapp_href') }}" target="_blank" rel="noopener">{{ config('storefront.contact.whatsapp') }}</a>
                بفرستید یا با
                <a href="{{ config('storefront.contact.phone_href') }}">{{ config('storefront.contact.phone') }}</a>
                تماس بگیرید.
            </p>

            <h2>پرسش‌های پرتکرار خرید عمده</h2>
            <div class="vp-faq">
                @include('partials.wholesale-faq')
            </div>

            <div class="vp-doc-links">
                <a class="vp-doc-link" href="{{ storefront_route('shop') }}">دیدن محصولات</a>
                <a class="vp-doc-link is-quiet" href="{{ storefront_route('franchise') }}">اخذ نمایندگی</a>
            </div>
        </div>
    </div>
</section>
@endsection
