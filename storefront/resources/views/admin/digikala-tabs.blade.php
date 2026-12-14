{{-- The four Digikala screens, one row of tabs. --}}
@php($waiting = \App\Models\DigikalaOrder::query()->where('is_cancelled', false)->where('next_status', 'processing')->count())
<nav class="vp-adm-range" aria-label="بخش‌های دیجی‌کالا">
    <a @class(['vp-adm-range-tab', 'is-on' => request()->routeIs('admin.digikala')]) href="{{ route('admin.digikala') }}">کالاها و تنظیمات</a>
    <a @class(['vp-adm-range-tab', 'is-on' => request()->routeIs('admin.digikala.orders')]) href="{{ route('admin.digikala.orders') }}">سفارش‌ها @if ($waiting)({{ fa_number($waiting) }})@endif</a>
    <a @class(['vp-adm-range-tab', 'is-on' => request()->routeIs('admin.digikala.questions')]) href="{{ route('admin.digikala.questions') }}">پرسش مشتری‌ها</a>
    <a @class(['vp-adm-range-tab', 'is-on' => request()->routeIs('admin.digikala.ticket*')]) href="{{ route('admin.digikala.tickets') }}">تیکت‌های پشتیبانی</a>
</nav>
