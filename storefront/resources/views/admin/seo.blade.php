@extends('layouts.admin')

@section('title', 'سئو برندها و دسته‌ها')

@section('content')
<div class="vp-adm-stack">

    <section class="vp-adm-card">
        <div class="vp-adm-card-head">
            <h2 class="vp-adm-card-title">این صفحه چه می‌کند؟</h2>
        </div>
        <p class="vp-adm-sub">
            متنی که این‌جا می‌نویسید همان چیزی است که گوگل زیر اسم صفحهٔ هر برند و هر دسته نشان می‌دهد.
            اگر خالی بماند، سایت خودش یک جملهٔ ساده جایش می‌گذارد. نوشتن چند جملهٔ واقعی دربارهٔ برند
            یا دسته و مدل‌هایی که دارید، کمک می‌کند در گوگل بهتر دیده شوید.
        </p>
    </section>

    @foreach ($brands as $brand)
        <section class="vp-adm-card">
            <div class="vp-adm-card-head">
                <h2 class="vp-adm-card-title">برند: {{ $brand->name }}</h2>
                <a class="vp-adm-clear" href="{{ route('brand', $brand) }}" target="_blank" rel="noopener">دیدن صفحه</a>
            </div>
            <form class="vp-adm-form" method="post" action="{{ route('admin.seo.brand', $brand) }}">
                @csrf
                <label for="b-{{ $brand->id }}">توضیح در گوگل</label>
                <textarea id="b-{{ $brand->id }}" name="description" rows="3" maxlength="500"
                          placeholder="مثلاً: خرید کفش {{ $brand->name }} با ارسال به سراسر ایران؛ مدل‌های ...">{{ old('description', $brand->description) }}</textarea>
                <label for="b-g-{{ $brand->id }}">راهنمای خرید زیر کفش‌ها</label>
                <textarea id="b-g-{{ $brand->id }}" name="seo_body" rows="10" maxlength="8000">{{ old('seo_body', $brand->seo_body) }}</textarea>
                <p class="vp-adm-sub">بندها را با یک خط خالی از هم جدا کنید. بندی که خط اولش با «؟» تمام شود، پرسش است و خط‌های بعدی جوابش؛ گوگل آن‌ها را به شکل پرسش‌وپاسخ می‌خواند. فقط در صفحهٔ اول فهرست نمایش داده می‌شود.</p>
                <button type="submit" class="vp-adm-apply">ذخیره</button>
            </form>
        </section>
    @endforeach

    @foreach ($categories as $category)
        <section class="vp-adm-card">
            <div class="vp-adm-card-head">
                <h2 class="vp-adm-card-title">دسته: {{ $category->name }}</h2>
                <a class="vp-adm-clear" href="{{ route('category', $category) }}" target="_blank" rel="noopener">دیدن صفحه</a>
            </div>
            <form class="vp-adm-form" method="post" action="{{ route('admin.seo.category', $category) }}">
                @csrf
                <label for="c-t-{{ $category->id }}">عنوان در گوگل</label>
                <input id="c-t-{{ $category->id }}" name="seo_title" maxlength="70"
                       value="{{ old('seo_title', $category->seo_title) }}"
                       placeholder="مثلاً: خرید {{ $category->name }} زنانه">
                <label for="c-d-{{ $category->id }}">توضیح در گوگل</label>
                <textarea id="c-d-{{ $category->id }}" name="seo_description" rows="3" maxlength="300"
                          placeholder="دو سه جمله دربارهٔ این دسته و مدل‌هایی که دارید">{{ old('seo_description', $category->seo_description) }}</textarea>
                <label for="c-g-{{ $category->id }}">راهنمای خرید زیر کفش‌ها</label>
                <textarea id="c-g-{{ $category->id }}" name="seo_body" rows="10" maxlength="8000">{{ old('seo_body', $category->seo_body) }}</textarea>
                <p class="vp-adm-sub">بندها را با یک خط خالی از هم جدا کنید. بندی که خط اولش با «؟» تمام شود، پرسش است و خط‌های بعدی جوابش؛ گوگل آن‌ها را به شکل پرسش‌وپاسخ می‌خواند. فقط در صفحهٔ اول فهرست نمایش داده می‌شود.</p>
                <button type="submit" class="vp-adm-apply">ذخیره</button>
            </form>
        </section>
    @endforeach
</div>
@endsection
