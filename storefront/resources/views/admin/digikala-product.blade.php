@extends('layouts.admin')

@section('title', 'دیجی‌کالا: '.$product->title)

@section('content')
<div class="vp-adm-stack">
    <a class="vp-adm-clear" href="{{ route('admin.digikala') }}">بازگشت به دیجی‌کالا</a>

    @if ($problem)
        <section class="vp-adm-card"><p class="vp-adm-empty">دیجی‌کالا جواب نداد: {{ $problem }}</p></section>
    @endif

    @if (! $section)
        <section class="vp-adm-card">
            <p class="vp-adm-empty">دستهٔ این کالا هنوز به دسته‌ای در دیجی‌کالا وصل نشده است. اول دسته را از صفحهٔ دیجی‌کالا وصل کنید.</p>
        </section>
    @elseif ($definitions !== [])
        <section class="vp-adm-card">
            <div class="vp-adm-card-head">
                <h2 class="vp-adm-card-title">ویژگی‌های «{{ $product->title }}» برای دیجی‌کالا</h2>
                <span class="vp-adm-card-more">دسته در دیجی‌کالا: {{ $section->dk_category_title ?: $section->dk_category_id }}</span>
            </div>
            <p class="vp-adm-sub">زیر هر خانه نوشته شده جوابش از کجا آمده. نگاه کنید، هر جا غلط است درستش کنید و «ذخیره» بزنید. بعد از ذخیره، همین جواب‌ها برای این کفش فرستاده می‌شود.</p>
            <details class="vp-adm-sub">
                <summary>متنی که از این کفش خوانده شد</summary>
                <p><strong>{{ $product->title }}</strong></p>
                <p>{{ filled($product->description) ? \Illuminate\Support\Str::limit(strip_tags((string) $product->description), 1200) : 'این کفش توضیحات ندارد — برای همین جای کمی پر می‌شود. توضیحات را در صفحهٔ خود کالا در پنل بنویسید (مثلاً «رویه چرم مصنوعی، زیره لاستیک، بندی، کفی طبی»).' }}</p>
            </details>

            @if ($missing)
                <p class="vp-adm-empty">این خانه‌های الزامی هنوز خالی است و تا پر نشوند این کفش فرستاده نمی‌شود: {{ implode('، ', $missing) }}</p>
            @endif

            <form class="vp-adm-form" method="post" action="{{ route('admin.digikala.product.answers', $product) }}">
                @csrf
                @if ($kinds['types'] !== [])
                    <label for="dk-type">نوع کالا <strong>(الزامی)</strong></label>
                    <select id="dk-type" name="product_type_id">
                        <option value="">همان نوعِ دسته{{ $section?->product_type_id && isset($kinds['types'][$section->product_type_id]) ? ' ('.$kinds['types'][$section->product_type_id].')' : '' }}</option>
                        @foreach ($kinds['types'] as $id => $text)
                            <option value="{{ $id }}" @selected((int) $listing?->product_type_id === $id)>{{ $text }}</option>
                        @endforeach
                    </select>
                    @if (! $listing?->product_type_id && ! $section?->product_type_id)
                        <p class="vp-adm-sub">خالی — باید انتخاب شود</p>
                    @endif
                @endif
                @foreach ($definitions as $attribute)
                    @php($answer = $answers[$attribute['id']] ?? ['value' => null, 'from' => null])
                    <label for="a-{{ $attribute['id'] }}">{{ $attribute['title'] }}@if ($attribute['required']) <strong>(الزامی)</strong>@endif</label>
                    @include('admin.digikala-attribute', ['attribute' => $attribute, 'value' => $answer['value']])
                    <span class="vp-adm-sub">
                        @if ($answer['from'])
                            {{ \App\Support\Digikala\Attributes::FROM[$answer['from']] }}
                        @elseif ($attribute['required'])
                            خالی — باید پر شود
                        @else
                            خالی
                        @endif
                    </span>
                @endforeach

                <button type="submit" class="vp-adm-apply">ذخیره برای همین کفش</button>
            </form>
        </section>
    @endif
</div>
@endsection
