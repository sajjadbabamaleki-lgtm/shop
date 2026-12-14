@extends('layouts.admin')

@section('title', 'دیجی‌کالا: برند '.$brand->name)

@section('content')
<div class="vp-adm-stack">
    <a class="vp-adm-clear" href="{{ route('admin.digikala') }}">بازگشت به دیجی‌کالا</a>

    @if ($problem)
        <section class="vp-adm-card"><p class="vp-adm-empty">دیجی‌کالا جواب نداد: {{ $problem }}</p></section>
    @endif

    <section class="vp-adm-card">
        <div class="vp-adm-card-head">
            <h2 class="vp-adm-card-title">برند «{{ $brand->name }}» در دیجی‌کالا</h2>
            @if ($map)
                <span class="vp-adm-card-more">الان: {{ $map->dk_brand_title ?: $map->dk_brand_id }}، {{ $map->original ? 'اصل' : 'غیراصل' }}</span>
            @endif
        </div>
        <form class="vp-adm-form" method="get" action="{{ route('admin.digikala.brand', $brand) }}">
            <label for="dk-find">اسم برند</label>
            <input id="dk-find" name="find" value="{{ $search }}">
            <button type="submit" class="vp-adm-apply">جست‌وجو</button>
        </form>

        <p class="vp-adm-sub">
            «اصل است» را فقط وقتی بزنید که کفش‌های این برند واقعاً اصل هستند و مدرکش را دارید.
            بدون تیک، کالا با برند «متفرقه» و با اشاره به این برند فرستاده می‌شود؛ این راه درست برای کالای مشابه است.
        </p>

        @foreach ($found as $item)
            <form class="vp-adm-inline" method="post" action="{{ route('admin.digikala.brand.choose', $brand) }}">
                @csrf
                <input type="hidden" name="dk_brand_id" value="{{ $item['id'] }}">
                <input type="hidden" name="dk_brand_title" value="{{ $item['text'] }}">
                <span>{{ $item['text'] }}</span>
                <label><input type="checkbox" name="original" value="1" @checked($map?->original && $map->dk_brand_id === $item['id'])> اصل است</label>
                <button type="submit" class="vp-adm-mini">همین</button>
            </form>
        @endforeach

        @if ($map)
            <form method="post" action="{{ route('admin.digikala.brand.forget', $brand) }}">
                @csrf
                <button type="submit" class="vp-adm-mini">قطع اتصال (فرستادن با «متفرقه»)</button>
            </form>
        @endif
    </section>
</div>
@endsection
