@extends('layouts.admin')

@section('title', 'قیف فروش')

{{--
    Where the people who meant to buy stopped. Four steps from one cohort —
    what started inside the period — so no step can outgrow the one before it
    because of a date boundary. The bars are the step's share of the first
    step; the sentence under each is its share of the step before, which is
    the number that says where the leak is.
--}}

@php
    $first = max(1, (int) $stages[0]['count']);
    $share = fn (int $part, int $whole): string => $whole > 0
        ? '٪'.fa_number((int) round($part / $whole * 100))
        : '—';
@endphp

@section('content')

<div class="vp-adm-range" role="group" aria-label="بازه گزارش">
    @foreach (\App\Support\Admin\DateRange::PRESETS as $key => $length)
        <a class="vp-adm-range-tab{{ $range->preset === $key ? ' is-on' : '' }}"
           href="{{ route('admin.funnel', ['range' => $key]) }}">{{ \App\Support\Admin\DateRange::LABELS[$key] }}</a>
    @endforeach

    <form class="vp-adm-range-custom" method="get" action="{{ route('admin.funnel') }}">
        <input type="hidden" name="range" value="custom">
        <label class="visually-hidden" for="vp-from">از تاریخ</label>
        <input id="vp-from" type="date" name="from" value="{{ $range->from->toDateString() }}">
        <label class="visually-hidden" for="vp-to">تا تاریخ</label>
        <input id="vp-to" type="date" name="to" value="{{ $range->to->toDateString() }}">
        <button type="submit">اعمال</button>
    </form>
</div>

<div class="vp-adm-grid">

    <section class="vp-adm-card vp-adm-span-2">
        <div class="vp-adm-card-head">
            <h2 class="vp-adm-card-title">از سبد تا پرداخت</h2>
            <span class="vp-adm-card-more">{{ fa_date($range->from) }} تا {{ fa_date($range->to) }}</span>
        </div>

        <ol class="vp-adm-funnel">
            @foreach ($stages as $i => $stage)
                <li class="vp-adm-funnel-step">
                    <div class="vp-adm-funnel-head">
                        <span class="vp-adm-funnel-name">{{ $stage['name'] }}</span>
                        <b class="vp-adm-funnel-num">{{ fa_number($stage['count']) }}</b>
                    </div>
                    <span class="vp-adm-funnel-bar" style="--w: {{ max(2, (int) round($stage['count'] / $first * 100)) }}%"></span>
                    <span class="vp-adm-funnel-note">
                        {{ $stage['note'] }}@if ($i > 0) — {{ $share($stage['count'], $stages[$i - 1]['count']) }} از مرحلهٔ قبل@endif
                    </span>
                </li>
            @endforeach
        </ol>

        @if ($since === null || \Illuminate\Support\Carbon::parse($since)->gt($range->from))
            <p class="vp-adm-hint">
                شمارش «سبد خرید» تازه شروع شده
                @if ($since)(از {{ fa_date(\Illuminate\Support\Carbon::parse($since)) }})@endif؛
                سبدهایی که پیش از این به سفارش تبدیل شده بودند ثبت نشده‌اند، پس این عدد چند روز طول می‌کشد تا کامل شود.
            </p>
        @endif
    </section>

    <section class="vp-adm-card">
        <div class="vp-adm-card-head">
            <h2 class="vp-adm-card-title">سفارش‌هایی که پرداخت نشدند</h2>
        </div>
        <ul class="vp-adm-list">
            <li><span>ثبت شد ولی پرداخت نشد</span><b>{{ fa_number(max(0, $stages[1]['count'] - $stages[3]['count'])) }}</b></li>
            <li><span>رزروشان بعد از یک ساعت آزاد شد</span><b>{{ fa_number($leftovers['lapsed']) }}</b></li>
            <li><span>لغو شد</span><b>{{ fa_number($leftovers['cancelled']) }}</b></li>
        </ul>
    </section>

    <section class="vp-adm-card vp-adm-span-3">
        <div class="vp-adm-card-head">
            <h2 class="vp-adm-card-title">نتیجهٔ هر درگاه</h2>
        </div>

        @if ($gateways->isEmpty())
            <p class="vp-adm-empty">در این بازه کسی به درگاه نرفته.</p>
        @else
            <table class="vp-admin-table">
                <thead><tr><th>درگاه</th><th>تلاش</th><th>پرداخت شد</th><th>درگاه نپذیرفت</th><th>مشتری انصراف داد</th><th>رفت و برنگشت</th></tr></thead>
                <tbody>
                @foreach ($gateways as $row)
                    <tr>
                        <td>{{ $row['label'] }}</td>
                        <td>{{ fa_number($row['tries']) }}</td>
                        <td>{{ fa_number($row['paid']) }} <small class="vp-adm-funnel-pct">{{ $share($row['paid'], $row['tries']) }}</small></td>
                        <td>{{ fa_number($row['refused']) }}</td>
                        <td>{{ fa_number($row['cancelled']) }}</td>
                        <td>{{ fa_number($row['gone']) }}@if ($row['pending']) <small class="vp-adm-funnel-pct">+{{ fa_number($row['pending']) }} در حال پرداخت</small>@endif</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif

        @if ($refusals->isNotEmpty())
            <h3 class="vp-adm-funnel-sub">آنچه درگاه‌ها در جواب نوشتند</h3>
            <ul class="vp-adm-list">
                @foreach ($refusals as $refusal)
                    <li><span>{{ $refusal->label }}: {{ \Illuminate\Support\Str::limit($refusal->failure, 140) }}</span><b>{{ fa_number((int) $refusal->times) }} بار</b></li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="vp-adm-card vp-adm-span-2">
        <div class="vp-adm-card-head">
            <h2 class="vp-adm-card-title">بیشتر به سبد رفتند</h2>
            <span class="vp-adm-card-more">کنار تعداد سفارش پرداخت‌شده</span>
        </div>

        @if ($products->isEmpty())
            <p class="vp-adm-empty">در این بازه کالایی به سبد اضافه نشده.</p>
        @else
            <table class="vp-admin-table">
                <thead><tr><th>کالا</th><th>سبد</th><th>خرید</th><th>تبدیل</th></tr></thead>
                <tbody>
                @foreach ($products as $row)
                    <tr>
                        <td><a href="{{ storefront_route('product', $row->slug) }}" target="_blank" rel="noopener">{{ $row->title }}</a></td>
                        <td>{{ fa_number((int) $row->baskets) }}</td>
                        <td>{{ fa_number((int) $row->orders) }}</td>
                        <td>{{ $share((int) $row->orders, (int) $row->baskets) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </section>

    <section class="vp-adm-card">
        <div class="vp-adm-card-head">
            <h2 class="vp-adm-card-title">تاس شانس</h2>
        </div>
        <ul class="vp-adm-list">
            <li><span>بازی کردند</span><b>{{ fa_number($dice['players']) }}</b></li>
            <li><span>برنده شدند</span><b>{{ fa_number($dice['winners']) }}</b></li>
            <li><span>با کد تاس خرید کردند</span><b>{{ fa_number($dice['paid']) }}</b></li>
            <li><span>تخفیف داده‌شده با کد تاس</span><b>{{ toman($dice['discount']) }} تومان</b></li>
        </ul>
    </section>
</div>
@endsection
