@extends('layouts.admin')

@section('title', 'لیست اسنپ‌پی')

@section('content')
<div class="vp-adm-stack">
    <section class="vp-adm-card">
        <div class="vp-adm-card-head"><h2 class="vp-adm-card-title">لیست کفش‌ها برای جستجوی اسنپ‌پی</h2></div>
        <p class="vp-adm-sub">اسنپ‌پی هر روز کفش‌های فروشگاه را از این آدرس برمی‌دارد و در جستجوی سرویس اعتباری‌اش نشان می‌دهد. خودش هر ساعت تازه می‌شود و کاری لازم ندارد.</p>
        <p><bdi dir="ltr">{{ $address }}</bdi></p>
        <p class="vp-adm-sub">{{ fa_number($count) }} کفش در لیست است؛ {{ fa_number($inStock) }} تا موجود.</p>
    </section>

    <section class="vp-adm-card">
        <div class="vp-adm-card-head"><h2 class="vp-adm-card-title">تغییرهایی که باید به اسنپ‌پی گفت</h2></div>
        <p class="vp-adm-sub">طبق قانون خود اسنپ‌پی، اگر نام یا لینک کفشی عوض شود باید به پشتیبانی‌شان خبر داد تا کفش از جستجویشان حذف نشود. هر تغییری این‌جا خودش ثبت می‌شود. بعد از این‌که به پشتیبانی اسنپ‌پی (۰۲۱۹۶۸۶۲۲۲۲) خبر دادید، دکمهٔ پایین را بزنید.</p>

        @if ($waiting->isEmpty())
            <p class="vp-adm-empty">تغییری نیست که گفته نشده باشد.</p>
        @else
            <table class="vp-admin-table">
                <thead><tr><th>کفش</th><th>چه شد</th><th>قبلاً</th><th>حالا</th><th>زمان</th></tr></thead>
                <tbody>
                @foreach ($waiting as $change)
                    <tr>
                        <td><bdi dir="ltr">#{{ $change->product_id }}</bdi></td>
                        <td>{{ $change->label() }}</td>
                        <td>{{ $change->old_value }}</td>
                        <td>{{ $change->new_value ?? '—' }}</td>
                        <td>{{ fa_date($change->detected_at) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <form method="post" action="{{ route('admin.snapppay-feed.told') }}">
                @csrf
                <button type="submit" class="vp-adm-apply">به پشتیبانی اسنپ‌پی خبر دادم</button>
            </form>
        @endif
    </section>

    @if ($told->isNotEmpty())
        <section class="vp-adm-card">
            <div class="vp-adm-card-head"><h2 class="vp-adm-card-title">تغییرهایی که گفته شده</h2></div>
            <table class="vp-admin-table">
                <thead><tr><th>کفش</th><th>چه شد</th><th>قبلاً</th><th>حالا</th><th>خبر داده شد</th></tr></thead>
                <tbody>
                @foreach ($told as $change)
                    <tr>
                        <td><bdi dir="ltr">#{{ $change->product_id }}</bdi></td>
                        <td>{{ $change->label() }}</td>
                        <td>{{ $change->old_value }}</td>
                        <td>{{ $change->new_value ?? '—' }}</td>
                        <td>{{ fa_date($change->acknowledged_at) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </section>
    @endif
</div>
@endsection
