@extends('layouts.admin')

@section('title', 'بررسی درگاه پرداخت')

{{--
    `php artisan payment:test`, from the panel. See GatewayCheckController:
    a lender's button that does not appear says nothing about why, and this
    prints the lender's own answer word for word.
--}}

@section('content')
<div class="vp-adm-stack">
    <section class="vp-adm-card">
        <div class="vp-adm-card-head">
            <h2 class="vp-adm-card-title">درگاه‌ها همین الان چه جوابی می‌دهند؟</h2>
        </div>

        <p class="vp-adm-note">
            همان سؤالی که صفحهٔ سفارش از اسنپ‌پی، ترب‌پی و زرین‌پال می‌پرسد، الان از همین سرور
            پرسیده می‌شود و جواب خودشان بدون تغییر چاپ می‌شود. هیچ پرداختی ثبت نمی‌شود.
            مبلغ را مثل جمع یک سبد واقعی بنویس.
        </p>

        <form class="vp-inv-bulk" method="post" action="{{ route('admin.gateway-check.run') }}">
            @csrf
            <label for="vp-gw-amount">مبلغ (تومان)</label>
            <input id="vp-gw-amount" class="vp-adm-cell is-wide" name="amount" inputmode="numeric"
                   value="{{ fa_number($toman ?? 3_000_000) }}">
            <button type="submit" class="vp-adm-apply">بپرس</button>
        </form>
    </section>

    @if ($output !== null)
        <section class="vp-adm-card">
            <div class="vp-adm-card-head">
                <h2 class="vp-adm-card-title">جواب</h2>
                <span class="vp-adm-card-more">این متن را کامل برای پشتیبانی بفرست</span>
            </div>
            <pre class="vp-gw-out" dir="auto">{{ $output }}</pre>
        </section>
    @endif
</div>
@endsection
