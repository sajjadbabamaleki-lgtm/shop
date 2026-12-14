@extends('layouts.admin')

@section('title', 'سفارش‌های دیجی‌کالا')

@section('content')
<div class="vp-adm-stack">
    @include('admin.digikala-tabs')

    <section class="vp-adm-card">
        <div class="vp-adm-card-head">
            <h2 class="vp-adm-card-title">سفارش‌هایی که در دیجی‌کالا گرفته‌ایم</h2>
            <form method="post" action="{{ route('admin.digikala.orders.pull') }}">
                @csrf
                <button type="submit" class="vp-adm-mini" @disabled(! $configured)>همین حالا از دیجی‌کالا بگیر</button>
            </form>
        </div>
        <p class="vp-adm-sub">
            این سفارش‌ها را خودمان ارسال می‌کنیم. هر چند دقیقه خودکار از دیجی‌کالا خوانده می‌شوند.
            وقتی سفارشی می‌آید، همان تعداد از موجودی فروشگاه کم می‌شود و اگر دیجی‌کالا لغوش کند، برمی‌گردد.
            هر کاری این‌جا بکنید (آماده‌سازی، کد رهگیری، ارسال، لغو) مستقیم در دیجی‌کالا ثبت می‌شود.
        </p>
        <nav class="vp-adm-range">
            <a @class(['vp-adm-range-tab', 'is-on' => $show === 'open']) href="{{ route('admin.digikala.orders', ['show' => 'open']) }}">نیاز به کار</a>
            <a @class(['vp-adm-range-tab', 'is-on' => $show !== 'open']) href="{{ route('admin.digikala.orders', ['show' => 'all']) }}">همه</a>
        </nav>
    </section>

    @forelse ($orders as $order)
        <section class="vp-adm-card">
            <div class="vp-adm-card-head">
                <h2 class="vp-adm-card-title">
                    <span class="vp-adm-badge">دیجی‌کالا</span>
                    مرسوله {{ fa_number($order->shipment_id) }}
                </h2>
                <span class="vp-adm-card-more">{{ collect([
                    $order->is_cancelled ? 'لغو شده' : ($order->status_label ?: $order->status),
                    $order->order_date ? 'ثبت '.$order->order_date : null,
                    $order->promise_date ? 'باید برسد تا '.$order->promise_date : null,
                ])->filter()->implode('، ') }}</span>
                </span>
            </div>

            @if ($order->note)
                <p class="vp-adm-note">{{ $order->note }}</p>
            @endif

            <p class="vp-adm-sub">
                {{ $order->customer_name }}@if ($order->customer_phone)، <bdi dir="ltr">{{ $order->customer_phone }}</bdi>@endif
                @if ($order->customer_address || $order->customer_postal_code)
                    <br>{{ collect([$order->customer_address, $order->customer_postal_code ? 'کد پستی '.$order->customer_postal_code : null])->filter()->implode('، ') }}
                @endif
            </p>

            <table class="vp-admin-table">
                <thead><tr><th>کالا</th><th>سایز</th><th>تعداد</th><th>مبلغ</th><th>کالای سایت</th><th></th></tr></thead>
                <tbody>
                @foreach ($order->items as $item)
                    <tr>
                        <td>{{ $item->title }}@if ($item->is_cancelled) (لغو شده)@endif</td>
                        <td>{{ $item->size }}</td>
                        <td>{{ fa_number($item->count) }}</td>
                        <td>{{ toman($item->price) }}</td>
                        <td>{{ $item->variant?->product?->title ?? 'به کالای سایت وصل نیست' }}</td>
                        <td data-label="">
                            @if (! $item->is_cancelled && $order->needsAction() && $order->cancel_reasons)
                                <form class="vp-adm-inline" method="post" action="{{ route('admin.digikala.orders.cancel', [$order, $item]) }}"
                                      onsubmit="return confirm('این قلم در دیجی‌کالا لغو می‌شود و برنمی‌گردد. مطمئنید؟')">
                                    @csrf
                                    <select name="reason_id" class="vp-adm-cell" aria-label="دلیل لغو">
                                        @foreach ($order->cancel_reasons as $reason)
                                            <option value="{{ data_get($reason, 'value') }}">{{ data_get($reason, 'text') }}</option>
                                        @endforeach
                                    </select>
                                    <button type="submit" class="vp-adm-mini">لغو</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>

            @if (! $order->is_cancelled)
                <form class="vp-adm-form" method="post" action="{{ route('admin.digikala.orders.track', $order) }}">
                    @csrf
                    <label for="t-{{ $order->id }}">کد رهگیری پست</label>
                    <input id="t-{{ $order->id }}" name="tracking_code" value="{{ $order->tracking_code }}" dir="ltr" maxlength="40">
                    <button type="submit" class="vp-adm-mini">ثبت کد رهگیری</button>
                </form>

                @if (isset(\App\Models\DigikalaOrder::STEPS[$order->next_status]))
                    <form class="vp-adm-form" method="post" action="{{ route('admin.digikala.orders.advance', $order) }}">
                        @csrf
                        <input type="hidden" name="status" value="{{ $order->next_status }}">
                        @if ($order->next_status === 'full_delivered_to_customer')
                            <label for="v-{{ $order->id }}">کد تحویل مشتری (اگر دیجی‌کالا خواسته)</label>
                            <input id="v-{{ $order->id }}" name="verification_code" inputmode="numeric" maxlength="12">
                        @endif
                        <button type="submit" class="vp-adm-apply">مرحلهٔ بعد: {{ \App\Models\DigikalaOrder::STEPS[$order->next_status] }}</button>
                    </form>
                @endif
            @endif
        </section>
    @empty
        <section class="vp-adm-card"><p class="vp-adm-empty">{{ $show === 'open' ? 'سفارشی منتظر کار نیست.' : 'هنوز سفارشی از دیجی‌کالا نیامده.' }}</p></section>
    @endforelse

    <div class="vp-adm-pager">{{ $orders->links('pagination.vikyplus') }}</div>
</div>
@endsection
