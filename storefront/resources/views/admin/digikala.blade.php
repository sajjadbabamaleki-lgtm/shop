@extends('layouts.admin')

@section('title', 'دیجی‌کالا')

{{--
    Sending this shop's shoes to its Digikala seller account. See
    `DigikalaController` for why the token is never a field here.
--}}

@section('content')
<div class="vp-adm-stack">

    @if (! $configured)
        <section class="vp-adm-card">
            <div class="vp-adm-card-head">
                <h2 class="vp-adm-card-title">هنوز به دیجی‌کالا وصل نیست</h2>
            </div>
            <p class="vp-adm-sub">
                توکن اختصاصی دیجی‌کالا (سرویس هاب، توکن اختصاصی) باید در تنظیمات برنامه روی لیارا با نام
                <bdi dir="ltr">DIGIKALA_TOKEN</bdi> گذاشته شود. توکن را هیچ‌جا در این پنل یا در پیام ننویسید.
                تا آن موقع می‌توانید درصد افزایش قیمت را تنظیم کنید، ولی جست‌وجوی دسته و برند و ارسال کالا کار نمی‌کند.
            </p>
        </section>
    @endif

    <section class="vp-adm-card">
        <div class="vp-adm-card-head">
            <h2 class="vp-adm-card-title">قیمت و ارسال در دیجی‌کالا</h2>
            <span class="vp-adm-card-more">
                @foreach (\App\Models\DigikalaListing::LABELS as $key => $label)
                    @if ($counts[$key] ?? 0)
                        {{ $label }}: {{ fa_number($counts[$key]) }}@if (! $loop->last)، @endif
                    @endif
                @endforeach
            </span>
        </div>
        <p class="vp-adm-sub">
            قیمت هر کالا در دیجی‌کالا = قیمت همان کالا در سایت، به‌علاوهٔ این درصد، رو به بالا رند به هزار تومان.
            دیجی‌کالا از هر فروش کمیسیون کم می‌کند؛ با کمیسیون حدود ۲۲ درصد، افزایش حدود ۲۸ درصد همان پولی را به دست شما می‌رساند که از سایت می‌رسد.
            برای هر کالا می‌توانید پایین‌تر قیمت جداگانه بنویسید.
        </p>
        <form class="vp-adm-form" method="post" action="{{ route('admin.digikala.settings') }}">
            @csrf
            <label for="dk-markup">درصد افزایش قیمت</label>
            <input id="dk-markup" name="markup_percent" inputmode="decimal" maxlength="6" value="{{ fa_number((float) $settings->markup_percent) }}">
            <label for="dk-ship">ارسال</label>
            <select id="dk-ship" name="shipping_type">
                <option value="seller" @selected($settings->shipping_type === 'seller')>خودم می‌فرستم</option>
                <option value="digikala" @selected($settings->shipping_type === 'digikala')>از انبار دیجی‌کالا</option>
                <option value="both" @selected($settings->shipping_type === 'both')>هر دو</option>
            </select>
            <label for="dk-lead">زمان آماده‌سازی (روز)</label>
            <input id="dk-lead" name="lead_time" inputmode="numeric" maxlength="3" value="{{ fa_number((int) $settings->lead_time) }}">
            <label for="dk-limit">حداکثر تعداد در هر سفارش</label>
            <input id="dk-limit" name="order_limit" inputmode="numeric" maxlength="3" value="{{ fa_number((int) $settings->order_limit) }}">
            <label for="dk-warranty">شناسهٔ گارانتی (خالی: اولین گزینهٔ دیجی‌کالا)</label>
            <input id="dk-warranty" name="warranty_id" inputmode="numeric" maxlength="12" value="{{ $settings->warranty_id }}">
            <button type="submit" class="vp-adm-apply">ذخیره</button>
        </form>
    </section>

    <section class="vp-adm-card">
        <div class="vp-adm-card-head">
            <h2 class="vp-adm-card-title">دسته‌ها</h2>
            <span class="vp-adm-card-more">هر دسته یک بار به دستهٔ دیجی‌کالا وصل می‌شود</span>
        </div>
        <table class="vp-admin-table">
            <thead><tr><th>دستهٔ سایت</th><th>در دیجی‌کالا</th><th></th></tr></thead>
            <tbody>
            @foreach ($categories as $category)
                @php($map = $categoryMaps->get($category->id))
                <tr>
                    <td>{{ $category->name }}</td>
                    <td>{{ $map ? ($map->dk_category_title ?: 'دستهٔ '.$map->dk_category_id) : 'وصل نشده' }}</td>
                    <td><a class="vp-adm-mini" href="{{ route('admin.digikala.category', $category) }}">{{ $map ? 'ویژگی‌ها' : 'وصل کن' }}</a></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </section>

    <section class="vp-adm-card">
        <div class="vp-adm-card-head">
            <h2 class="vp-adm-card-title">برندها</h2>
            <span class="vp-adm-card-more">برند وصل‌نشده با «متفرقه» فرستاده می‌شود</span>
        </div>
        <p class="vp-adm-sub">
            اگر کفش یک برند اصل نیست، تیک «اصل است» را نزنید. دیجی‌کالا برای کالای غیراصل جای جدا دارد
            (برند «متفرقه» با اشاره به برند مشابه) و فرستادن کالای غیراصل به اسم برند اصلی جریمه دارد.
        </p>
        <table class="vp-admin-table">
            <thead><tr><th>برند سایت</th><th>در دیجی‌کالا</th><th>اصل؟</th><th></th></tr></thead>
            <tbody>
            @foreach ($brands as $brand)
                @php($map = $brandMaps->get($brand->id))
                <tr>
                    <td>{{ $brand->name }}</td>
                    <td>{{ $map ? ($map->dk_brand_title ?: 'برند '.$map->dk_brand_id) : 'متفرقه' }}</td>
                    <td>{{ $map ? ($map->original ? 'اصل' : 'غیراصل، مشابه این برند') : '' }}</td>
                    <td><a class="vp-adm-mini" href="{{ route('admin.digikala.brand', $brand) }}">{{ $map ? 'تغییر' : 'وصل کن' }}</a></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </section>

    <section class="vp-adm-card">
        <div class="vp-adm-card-head">
            <h2 class="vp-adm-card-title">کالاها</h2>
            <form class="vp-adm-filters" method="get" action="{{ route('admin.digikala') }}" role="search">
                <label class="visually-hidden" for="dk-q">جست‌وجو</label>
                <input id="dk-q" class="vp-adm-search" type="search" name="q" value="{{ $q }}" placeholder="نام کالا">
                <button type="submit" class="vp-adm-apply">جست‌وجو</button>
            </form>
        </div>
        <p class="vp-adm-sub">
            کالاها را تیک بزنید و «ارسال به دیجی‌کالا» را بزنید (هر بار حداکثر {{ fa_number(\App\Http\Controllers\Admin\DigikalaController::PER_PRESS) }} کالا).
            دیجی‌کالا هر کالای تازه را اول بررسی می‌کند؛ بعد از تأیید، سایزها و قیمت و موجودی خودبه‌خود فرستاده می‌شوند
            و از آن به بعد هر تغییر قیمت یا موجودی در سایت به دیجی‌کالا هم می‌رسد.
        </p>

        <form id="dk-send" method="post" action="{{ route('admin.digikala.send') }}"
              onsubmit="return confirm('کالاهای تیک‌خورده برای بررسی به دیجی‌کالا فرستاده می‌شوند. ادامه؟')">
            @csrf
        </form>

        <table class="vp-admin-table">
            <thead><tr><th></th><th>کالا</th><th>قیمت سایت</th><th>قیمت دیجی‌کالا</th><th>قیمت جداگانه (تومان)</th><th>وضعیت</th></tr></thead>
            <tbody>
            @foreach ($rows as $row)
                @php($product = $row['product'])
                @php($listing = $row['listing'])
                <tr>
                    <td>
                        @if ($row['blocker'] === null && ! in_array($listing?->status, ['submitted', 'live'], true))
                            <input type="checkbox" name="products[]" value="{{ $product->id }}" form="dk-send" aria-label="انتخاب {{ $product->title }}">
                        @endif
                    </td>
                    <td>{{ $product->displayName() }}</td>
                    <td>{{ $row['site'] === null ? '' : toman($row['site']) }}</td>
                    <td>{{ $row['digikala'] === null ? '' : toman($row['digikala']) }}</td>
                    <td data-label="">
                        <form class="vp-adm-inline" method="post" action="{{ route('admin.digikala.price', $product) }}">
                            @csrf
                            <input class="vp-adm-cell is-wide" name="price_override" inputmode="numeric" placeholder="خودکار"
                                   value="{{ $listing?->price_override ? intdiv($listing->price_override, 10) : '' }}" aria-label="قیمت جداگانهٔ {{ $product->title }}">
                            <button type="submit" class="vp-adm-mini">ثبت</button>
                        </form>
                    </td>
                    <td>
                        {{ $listing ? $listing->label() : 'ارسال نشده' }}
                        @if ($row['blocker'])
                            <div class="vp-adm-sub">{{ $row['blocker'] }}</div>
                        @elseif ($listing?->note)
                            <div class="vp-adm-sub">{{ $listing->note }}</div>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>

        <div class="vp-adm-pager">{{ $products->links('pagination.vikyplus') }}</div>

        <div class="vp-adm-form">
            <button type="submit" form="dk-send" class="vp-adm-apply" @disabled(! $configured)>ارسال به دیجی‌کالا</button>
            <form method="post" action="{{ route('admin.digikala.follow-up') }}">
                @csrf
                <button type="submit" class="vp-adm-mini" @disabled(! $configured)>همین حالا وضعیت را از دیجی‌کالا بپرس</button>
            </form>
        </div>
    </section>
</div>
@endsection
