@extends('layouts.admin')

@section('title', 'تیکت‌های پشتیبانی دیجی‌کالا')

@section('content')
<div class="vp-adm-stack">
    @include('admin.digikala-tabs')

    @if ($problem)
        <section class="vp-adm-card"><p class="vp-adm-empty">دیجی‌کالا جواب نداد: {{ $problem }}</p></section>
    @endif

    <section class="vp-adm-card">
        <p class="vp-adm-sub">گفت‌وگوهای فروشگاه با پشتیبانی دیجی‌کالا. تیکت تازه را فعلاً از پنل خود دیجی‌کالا باز کنید؛ خواندن و جواب دادن این‌جاست.</p>
        @if ($tickets === [])
            @unless ($problem)<p class="vp-adm-empty">تیکتی نیست.</p>@endunless
        @else
            <table class="vp-admin-table">
                <thead><tr><th>شماره</th><th>موضوع</th><th>وضعیت</th><th>آخرین تغییر</th><th></th></tr></thead>
                <tbody>
                @foreach ($tickets as $t)
                    <tr>
                        <td><bdi dir="ltr">{{ data_get($t, 'request_id') }}</bdi></td>
                        <td>{{ data_get($t, 'title') }}@if (data_get($t, 'has_unread_message')) <strong>(پیام تازه)</strong>@endif</td>
                        <td>{{ ['open' => 'باز', 'assigned' => 'ارجاع شده', 'in_progress' => 'در حال بررسی', 'on_hold' => 'منتظر', 'resolved' => 'حل شده', 'closed' => 'بسته'][data_get($t, 'status')] ?? data_get($t, 'status') }}</td>
                        <td>{{ \Illuminate\Support\Str::limit((string) data_get($t, 'updated_at'), 10, '') }}</td>
                        <td><a class="vp-adm-mini" href="{{ route('admin.digikala.ticket', (int) data_get($t, 'id')) }}">باز کن</a></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </section>
</div>
@endsection
