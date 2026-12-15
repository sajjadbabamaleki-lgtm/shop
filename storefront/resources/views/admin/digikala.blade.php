@extends('layouts.admin')

@section('title', 'دیجی‌کالا')

{{--
    Sending this shop's shoes to its Digikala seller account. The token is
    pasted here locked to this server's key and never shown back — see
    `DigikalaController` and `App\Support\Digikala\Keys`.
--}}

@section('content')
<div class="vp-adm-stack">
    @include('admin.digikala-tabs')

    @php($boxStyle = 'width:100%;font:13px/1.6 monospace;padding:12px;border-radius:12px;border:1px solid rgba(16,17,17,.15);box-sizing:border-box;background:transparent;color:inherit')
    <section class="vp-adm-card" id="dk-connect">
        <div class="vp-adm-card-head">
            <h2 class="vp-adm-card-title">{{ $configured ? 'به دیجی‌کالا وصل است' : 'وصل کردن به دیجی‌کالا' }}</h2>
        </div>
        @if ($errors->has('key') || $errors->has('token'))
            <p class="vp-adm-sub" style="color:#B3261E">{{ $errors->first('key') ?: $errors->first('token') }}</p>
        @endif

        @if (! $publicKey)
            <p class="vp-adm-sub">
                <strong>قدم ۱.</strong> دیجی‌کالا در صفحهٔ «توکن اختصاصی» یک «کلید عمومی» می‌خواهد. این دکمه آن را روی سرور سایت می‌سازد؛
                نیمهٔ محرمانه‌اش همیشه روی سرور می‌ماند و جایی نمی‌رود. فقط یک بار لازم است.
            </p>
            <form method="post" action="{{ route('admin.digikala.key') }}">
                @csrf
                <button type="submit" class="vp-adm-apply">ساخت کلید</button>
            </form>
        @else
            <p class="vp-adm-sub">
                <strong>قدم ۱.</strong> «کپی کلید عمومی» را بزنید و آن را در صفحهٔ «توکن اختصاصی» دیجی‌کالا (سرویس هاب)، در کادر «کلید عمومی» بگذارید و «ثبت کلید عمومی» را بزنید.
                این کلید محرمانه نیست.
            </p>
            <textarea id="dk-public-key" rows="5" readonly dir="ltr" style="{{ $boxStyle }}">{{ $publicKey }}</textarea>
            <p><button type="button" class="vp-adm-mini" id="dk-copy-key">کپی کلید عمومی</button> <span id="dk-copied" class="vp-adm-sub" hidden>کپی شد.</span></p>
            <script>
                document.getElementById('dk-copy-key').addEventListener('click', function () {
                    var box = document.getElementById('dk-public-key');
                    var done = function () { document.getElementById('dk-copied').hidden = false; };
                    if (navigator.clipboard) { navigator.clipboard.writeText(box.value).then(done, function () { box.select(); document.execCommand('copy'); done(); }); }
                    else { box.select(); document.execCommand('copy'); done(); }
                });
            </script>

            <p class="vp-adm-sub">
                <strong>قدم ۲.</strong> در صفحهٔ توکن اختصاصی دیجی‌کالا «اعتبارسنجی» را بزنید، «کد اعتبارسنجی» را کامل کپی کنید و این‌جا بگذارید.
                سایت آن را با کلید خودش باز می‌کند، از دیجی‌کالا توکن می‌گیرد و نگه می‌دارد. این کد را در هیچ پیام یا چتی نفرستید.
            </p>
            @if ($settings->token_saved_at)
                <p class="vp-adm-sub">
                    توکن در {{ fa_date($settings->token_saved_at) }} گرفته شد{{ $settings->refresh_expires_at ? ' و تا '.fa_date($settings->refresh_expires_at).' خودش تازه می‌شود' : '' }}.
                    اگر دیجی‌کالا کد تازه داد، همین‌جا بگذارید.
                </p>
            @endif
            <form method="post" action="{{ route('admin.digikala.token') }}" autocomplete="off">
                @csrf
                <textarea name="token" rows="4" dir="ltr" style="{{ $boxStyle }}" placeholder="کد اعتبارسنجی از صفحهٔ دیجی‌کالا" autocomplete="off" spellcheck="false"></textarea>
                <p><button type="submit" class="vp-adm-apply">ذخیره و گرفتن توکن</button></p>
            </form>

            @if ($configured)
                <p class="vp-adm-sub">
                    <strong>قدم ۳.</strong> در صفحهٔ توکن اختصاصی دیجی‌کالا «ثبت وب‌هوک» را بزنید و این آدرس را بدهید («کپی آدرس»):
                </p>
                <p><bdi dir="ltr" id="dk-webhook" style="word-break:break-all">{{ $webhook }}</bdi></p>
                <p><button type="button" class="vp-adm-mini" id="dk-copy-hook">کپی آدرس</button> <span id="dk-hook-copied" class="vp-adm-sub" hidden>کپی شد.</span></p>
                <script>
                    document.getElementById('dk-copy-hook').addEventListener('click', function () {
                        var text = document.getElementById('dk-webhook').textContent.trim();
                        var done = function () { document.getElementById('dk-hook-copied').hidden = false; };
                        if (navigator.clipboard) { navigator.clipboard.writeText(text).then(done, done); } else { done(); }
                    });
                </script>
            @endif
        @endif

        @if (! $configured)
            <p class="vp-adm-sub">تا وصل نشده، می‌توانید درصد افزایش قیمت را تنظیم کنید، ولی جست‌وجوی دسته و برند و ارسال کالا کار نمی‌کند.</p>
        @endif
    </section>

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
            <p class="vp-adm-sub">ارسال: خودمان مستقیم برای مشتری می‌فرستیم. کالا به انبار دیجی‌کالا نمی‌رود.</p>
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
                    <td>
                        {{ $product->displayName() }}
                        @if ($row['blocker'] === null)
                            <div><a class="vp-adm-mini" href="{{ route('admin.digikala.product', $product) }}">ویژگی‌ها</a></div>
                        @endif
                    </td>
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
