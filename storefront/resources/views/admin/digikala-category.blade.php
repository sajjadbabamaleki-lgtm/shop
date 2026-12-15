@extends('layouts.admin')

@section('title', 'دیجی‌کالا: دستهٔ '.$category->name)

@section('content')
<div class="vp-adm-stack">
    <a class="vp-adm-clear" href="{{ route('admin.digikala') }}">بازگشت به دیجی‌کالا</a>

    @if ($problem)
        <section class="vp-adm-card"><p class="vp-adm-empty">دیجی‌کالا جواب نداد: {{ $problem }}</p></section>
    @endif

    <section class="vp-adm-card">
        <div class="vp-adm-card-head">
            <h2 class="vp-adm-card-title">دستهٔ «{{ $category->name }}» در دیجی‌کالا</h2>
            @if ($map)
                <span class="vp-adm-card-more">الان: {{ $map->dk_category_title ?: $map->dk_category_id }}</span>
            @endif
        </div>
        <form class="vp-adm-form" method="get" action="{{ route('admin.digikala.category', $category) }}">
            <label for="dk-find">یک کلمه از اسم دسته در دیجی‌کالا</label>
            <input id="dk-find" name="find" value="{{ $search }}" placeholder="مثلاً: کتانی زنانه">
            <button type="submit" class="vp-adm-apply">جست‌وجو</button>
        </form>

        @if ($search !== '' && $found === [] && ! $problem)
            <p class="vp-adm-empty">دسته‌ای با این کلمه پیدا نشد.</p>
        @endif

        @foreach ($found as $item)
            <form class="vp-adm-inline" method="post" action="{{ route('admin.digikala.category.choose', $category) }}">
                @csrf
                <input type="hidden" name="dk_category_id" value="{{ $item['id'] }}">
                <input type="hidden" name="dk_category_title" value="{{ $item['text'] }}">
                <span>{{ $item['text'] }}</span>
                @if ($item['leaf'])
                    <button type="submit" class="vp-adm-mini">همین</button>
                @else
                    <span class="vp-adm-sub">زیردسته دارد؛ دقیق‌تر جست‌وجو کنید</span>
                @endif
            </form>
        @endforeach
    </section>

    @if ($map)
        <section class="vp-adm-card">
            <div class="vp-adm-card-head">
                <h2 class="vp-adm-card-title">ویژگی‌هایی که دیجی‌کالا برای این دسته می‌خواهد</h2>
                <span class="vp-adm-card-more">پیش‌فرض همهٔ کفش‌های این دسته</span>
            </div>
            <p class="vp-adm-sub"><strong>این صفحهٔ دسته است، نه صفحهٔ یک کفش.</strong> ویژگی‌های پرشدهٔ هر کفش را در «بازگشت به دیجی‌کالا» ← زیر همان کفش ← «ویژگی‌ها» ببینید. هر چه در اسم و توضیحات خودِ هر کفش نوشته شده باشد (جنس رویه و زیره، ارتفاع پاشنه، نوع ساق، زیپ یا کش…) خودکار جای این‌ها را می‌گیرد. این‌جا جواب معمولِ این دسته را بزنید (مثلاً کفی «ساده»)؛ کفشی که در توضیحاتش چیز دیگری نوشته شده (مثلاً «کفی طبی») جواب خودش را می‌گیرد، و در صفحهٔ هر کفش هم می‌شود عوضش کرد.</p>
            <form class="vp-adm-form" method="post" action="{{ route('admin.digikala.category.details', $category) }}">
                @csrf
                @php($saved = (array) $map->attributes)
                @if ($kinds['types'] !== [])
                    <label for="dk-type">نوع کالا <strong>(الزامی)</strong></label>
                    <select id="dk-type" name="product_type_id">
                        <option value="">انتخاب کنید</option>
                        @foreach ($kinds['types'] as $id => $text)
                            <option value="{{ $id }}" @selected((int) $map->product_type_id === $id)>{{ $text }}</option>
                        @endforeach
                    </select>
                    <p class="vp-adm-sub">نوع معمولِ کفش‌های این دسته. برای کفشی که فرق دارد، در «ویژگی‌ها»ی همان کفش عوضش کنید.</p>
                @endif
                @if ($kinds['divisions'] !== [])
                    <label for="dk-division">زیرگروه</label>
                    <select id="dk-division" name="division_id">
                        <option value="">انتخاب کنید</option>
                        @foreach ($kinds['divisions'] as $id => $text)
                            <option value="{{ $id }}" @selected((int) $map->division_id === $id)>{{ $text }}</option>
                        @endforeach
                    </select>
                @endif
                <label for="dk-origin">مبدأ کالا <strong>(الزامی)</strong></label>
                <select id="dk-origin" name="origin">
                    <option value="">انتخاب کنید</option>
                    @foreach (\App\Models\DigikalaCategoryMap::ORIGINS as $key => $text)
                        <option value="{{ $key }}" @selected($map->origin === $key)>{{ $text }}</option>
                    @endforeach
                </select>
                <p class="vp-adm-sub">«شناسه عمومی» دیجی‌کالا از همین انتخاب می‌آید: تولید داخل ۲۷۲۰۰۰۰۰۶۸۴۹۴، وارداتی ۲۷۱۰۰۰۰۰۶۸۴۹۵.</p>
                <label for="dk-mefa">شناسهٔ دیگر (اختیاری)</label>
                <input id="dk-mefa" name="general_mefa_id" inputmode="numeric" value="{{ $map->general_mefa_id }}">
                <p class="vp-adm-sub">فقط اگر دیجی‌کالا برای این دسته شناسهٔ دیگری نشان داد، این‌جا بزنید.</p>
                @foreach ($attributes as $attribute)
                    @php($value = $saved[(string) $attribute['id']] ?? null)
                    <label for="a-{{ $attribute['id'] }}">{{ $attribute['title'] }}@if ($attribute['required']) <strong>(الزامی)</strong>@endif</label>
                    @include('admin.digikala-attribute', ['attribute' => $attribute, 'value' => $value])
                @endforeach

                <label for="p-l">طول بسته (سانتی‌متر)</label>
                <input id="p-l" name="package_length" inputmode="numeric" value="{{ $map->package_length }}">
                <label for="p-w">عرض بسته (سانتی‌متر)</label>
                <input id="p-w" name="package_width" inputmode="numeric" value="{{ $map->package_width }}">
                <label for="p-h">ارتفاع بسته (سانتی‌متر)</label>
                <input id="p-h" name="package_height" inputmode="numeric" value="{{ $map->package_height }}">
                <label for="p-g">وزن با بسته (گرم)</label>
                <input id="p-g" name="package_weight" inputmode="numeric" value="{{ $map->package_weight }}">

                <button type="submit" class="vp-adm-apply">ذخیره</button>
            </form>
        </section>
    @endif
</div>
@endsection
