@extends('admin.print.sheet')

@section('title', 'تعیین وضعیت سفارش‌ها — '.$windows[$days])

{{-- Landscape A4: ten columns do not fit a portrait sheet at a size anybody
     can read in a stockroom. See `.is-status` in print-sheet.css. --}}
@section('sheet_class', 'is-status')

@section('tools')
    @foreach ($windows as $d => $label)
        <a href="{{ route('admin.orders.sheet', ['days' => $d]) }}" @class(['is-on' => $d === $days])>{{ $label }}</a>
    @endforeach
@endsection

@section('content')
<header class="vp-status-head">
    <h1>تعیین وضعیت سفارش‌ها</h1>
    <p class="vp-soft">سفارش‌های تأییدشده‌ای که هنوز ارسال نشده‌اند — {{ $windows[$days] }} — {{ fa_number($count) }} سفارش — چاپ {{ fa_moment(now()) }}</p>
</header>

@forelse ($byDay as $day => $orders)
    <section class="vp-status-day">
        <h2>{{ fa_day($orders->first()->placed_at) }} <span class="vp-soft">— {{ fa_number($orders->count()) }} سفارش</span></h2>

        <table class="vp-status-table">
            <thead>
                <tr>
                    <th>ساعت</th>
                    <th>سفارش</th>
                    <th>سفارش‌دهنده</th>
                    <th>کالا و رنگ</th>
                    <th>سایز</th>
                    <th>تعداد</th>
                    <th>آدرس</th>
                    <th>وضعیت فعلی</th>
                    <th>انجام شد</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($orders as $placed)
                    @foreach ($placed->items as $item)
                        <tr @class(['is-first' => $loop->first])>
                            @if ($loop->first)
                                <td rowspan="{{ $placed->items->count() }}">
                                    <bdi dir="ltr">{{ $placed->placed_at->copy()->setTimezone('Asia/Tehran')->format('H:i') }}</bdi>
                                    @if ($placed->placed_at->lt(now()->subDay()))
                                        <br><b class="vp-status-late">{{ fa_number((int) $placed->placed_at->diffInDays(now())) }} روز منتظر</b>
                                    @endif
                                </td>
                                <td rowspan="{{ $placed->items->count() }}">
                                    <bdi dir="ltr">{{ $placed->number }}</bdi>
                                    @if ($placed->label_print_count > 0)
                                        <br><b class="vp-status-late">برچسب چاپ شده</b>
                                    @endif
                                </td>
                                <td rowspan="{{ $placed->items->count() }}">
                                    <b>{{ $placed->contact_name }}</b><br>
                                    <bdi dir="ltr" class="vp-soft">{{ $placed->contact_phone }}</bdi>
                                </td>
                            @endif
                            <td>{{ $item->titleWithColour() }}</td>
                            <td>{{ is_numeric($item->size_value) ? fa_number((int) $item->size_value) : $item->size_value }}</td>
                            <td>{{ fa_number($item->quantity) }}</td>
                            @if ($loop->first)
                                <td rowspan="{{ $placed->items->count() }}" class="vp-status-address">
                                    {{ collect([$placed->province, $placed->city])->filter()->implode('، ') }}
                                    @if ($placed->province || $placed->city)<br>@endif
                                    {{ $placed->address }}
                                    @if ($placed->postal_code)<br><span class="vp-soft">کد پستی: <bdi dir="ltr">{{ $placed->postal_code }}</bdi></span>@endif
                                </td>
                                <td rowspan="{{ $placed->items->count() }}">{{ $placed->statusLabel() }}</td>
                                <td rowspan="{{ $placed->items->count() }}" class="vp-status-box" aria-label="انجام شد"></td>
                            @endif
                        </tr>
                    @endforeach
                @endforeach
            </tbody>
        </table>
    </section>
@empty
    <p class="vp-status-none">سفارش تأییدشده‌ای که منتظر ارسال باشد نیست. ✓</p>
@endforelse
@endsection
