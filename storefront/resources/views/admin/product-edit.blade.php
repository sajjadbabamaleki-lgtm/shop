@extends('layouts.admin')

@section('title', $product->exists ? $product->title : 'محصول تازه')

{{--
    One product: what it is, what sizes it comes in, and its photographs.

    Adding a size does two things at once and says so — it creates the SKU for
    the whole platform and opens it for sale at this branch, at a price typed
    here. A SKU with no offer anywhere would be invisible, and invisible in a
    way nobody finds for a week.

    The three cards are in the order the work is done: the product has to exist
    before it can have a size, and it needs a size before it can be sold. Until
    it is saved once the right-hand column says so rather than showing forms
    that would have nothing to attach to.
--}}

@section('content')
<div class="vp-adm-head">
    <p class="vp-adm-sub">
        @if ($product->exists)
            <bdi dir="ltr">{{ $product->slug }}</bdi>
        @else
            بعد از ثبت، سایز و عکس اضافه می‌شود.
        @endif
    </p>

    <div class="vp-adm-head-side">
        <a class="vp-adm-clear" href="{{ route('admin.catalogue') }}">بازگشت به کاتالوگ</a>
    </div>
</div>

<div class="vp-adm-grid">

    <section class="vp-adm-card vp-adm-span-2">
        <div class="vp-adm-card-head">
            <h2 class="vp-adm-card-title">مشخصات</h2>
        </div>

        <form class="vp-adm-form" method="post" action="{{ $product->exists ? route('admin.product.update', $product) : route('admin.product.store') }}">
            @csrf

            <label for="p-title">نام</label>
            <input id="p-title" name="title" value="{{ old('title', $product->title) }}" required maxlength="160">
            @if ($product->exists && $product->displayName() !== $product->title)
                <p class="vp-adm-hint">در فروشگاه با رنگش دیده می‌شود: <b>{{ $product->displayName() }}</b></p>
            @endif

            <div class="vp-adm-form-row">
                <div class="vp-adm-form">
                    <label for="p-short">نام کوتاه</label>
                    <input id="p-short" name="short_title" value="{{ old('short_title', $product->short_title) }}" maxlength="80">
                </div>
                <div class="vp-adm-form">
                    <label for="p-brand">برند</label>
                    <select id="p-brand" name="brand_id">
                        <option value="">بدون برند</option>
                        @foreach ($brands as $brand)
                            <option value="{{ $brand->id }}" @selected(old('brand_id', $product->brand_id) == $brand->id)>{{ $brand->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <span class="vp-adm-form-label">دسته‌بندی</span>
            <div class="vp-adm-weekdays">
                @foreach ($categories as $category)
                    <label>
                        <input type="checkbox" name="categories[]" value="{{ $category->id }}"
                               @checked($product->exists && $product->categories->contains($category->id))>
                        <span>{{ $category->name }}</span>
                    </label>
                @endforeach
            </div>

            <label for="p-desc">توضیح</label>
            <textarea id="p-desc" name="description" rows="4" maxlength="4000">{{ old('description', $product->description) }}</textarea>

            <div class="vp-adm-form-row">
                <div class="vp-adm-form">
                    <label for="p-material">جنس</label>
                    <input id="p-material" name="material" value="{{ old('material', $product->material) }}" maxlength="120">
                </div>
                <div class="vp-adm-form">
                    <label for="p-use">مناسب برای</label>
                    <input id="p-use" name="use_case" value="{{ old('use_case', $product->use_case) }}" maxlength="120">
                </div>
            </div>

            <label for="p-care">نگهداری</label>
            <input id="p-care" name="care_instructions" value="{{ old('care_instructions', $product->care_instructions) }}" maxlength="400">

            <div class="vp-adm-form-row">
                <div class="vp-adm-form">
                    <label for="p-status">وضعیت</label>
                    <select id="p-status" name="status">
                        <option value="active" @selected(old('status', $product->status) === 'active')>فعال</option>
                        <option value="archived" @selected(old('status', $product->status) === 'archived')>غیرفعال</option>
                    </select>
                </div>
                <div class="vp-adm-form">
                    <label for="p-published">تاریخ انتشار</label>
                    {{-- Empty means unpublished: `purchasable()` asks for a date in
                         the past, so a product with none never reaches the shop.
                         A new product opens with today already in the box — see
                         `CatalogueController::create()` for why that is a fix and
                         not a default — and this line is here because «فعال» next
                         to an empty date reads like a shoe that is on the site. --}}
                    <input id="p-published" type="date" name="published_at"
                           value="{{ old('published_at', $product->published_at?->format('Y-m-d')) }}">
                    <span class="vp-adm-card-more">خالی بگذاری، روی سایت دیده نمی‌شود</span>
                </div>
            </div>

            <button type="submit" class="vp-adm-apply">{{ $product->exists ? 'ثبت' : 'ساختن محصول' }}</button>
        </form>
    </section>

    @if ($product->exists)
        {{--
            The photographs, numbered, and moved by dragging them.

            «کادرها از یک تا ده شماره داشته باشن و بشه با دست همونجا ترکشون کرد
            جابجاشون مثلا دستمو بزارم رو عکس شماره پنج بکشم ببرم بزارمش تو
            جایگاه یک» — so a number on every tile and nothing else to learn.
            An earlier pass put «جلوتر», «عقب‌تر» and «اصلی کن» on each one and
            the answer was «جلوتر عقبتر چیه اصلی کن چیه»: three buttons asking
            to be understood, where picking the thing up and putting it down
            needs no explanation at all.

            **Number one is the main photograph.** Dragging a shot into first
            place is how it becomes the one on the card — there is no separate
            switch to disagree with the order.

            The order saves itself on drop, so there is no button for that
            either. `data-vp-shots-save` is the address it posts to.

            **What this costs, said plainly:** reordering now needs JavaScript,
            where the arrows did not. Deleting still does not, and neither does
            anything else on this screen.
        --}}
        <section class="vp-adm-card">
            <div class="vp-adm-card-head">
                <h2 class="vp-adm-card-title">عکس‌ها</h2>
                <span class="vp-adm-card-more">شمارهٔ ۱ عکس اصلی است — برای جابه‌جایی، عکس را بکش و رها کن</span>
            </div>

            @if ($product->media->isEmpty())
                <p class="vp-adm-empty">هنوز عکسی ندارد.</p>
            @else
                <div class="vp-adm-shots"
                     data-vp-shots
                     data-vp-shots-save="{{ route('admin.product.media.order', $product) }}">
                    @foreach ($product->media as $shot)
                        <figure @class(['vp-adm-shot', 'is-primary' => $loop->first])
                                data-vp-shot="{{ $shot->id }}">
                            <span class="vp-adm-shot-no">{{ fa_number($loop->iteration) }}</span>
                            <img src="{{ photo_thumb($shot->path) }}" alt="" draggable="false">
                            <figcaption>
                                <form method="post" action="{{ route('admin.product.media.delete', [$product, $shot]) }}">
                                    @csrf
                                    <button type="submit" class="vp-adm-mini is-bad">حذف</button>
                                </form>
                            </figcaption>
                        </figure>
                    @endforeach
                </div>

                <p class="vp-adm-hint" data-vp-shots-said aria-live="polite"></p>
            @endif

            <form class="vp-adm-form" method="post" action="{{ route('admin.product.media.store', $product) }}" enctype="multipart/form-data">
                @csrf
                <label for="p-photo">عکس‌های تازه</label>
                {{-- `multiple`: «باید بشه همشو باهم سلکت کرد آورد». The order
                     they are picked in is the order they are numbered in. --}}
                <input id="p-photo" type="file" name="photos[]" accept="image/*" multiple required>
                <span class="vp-adm-hint">می‌توانی چند عکس را با هم انتخاب کنی؛ به ترتیبی که انتخاب می‌کنی شماره می‌خورند.</span>
                <button type="submit" class="vp-adm-apply">بارگذاری</button>
            </form>
        </section>

        <section class="vp-adm-card vp-adm-span-3">
            <div class="vp-adm-card-head">
                <h2 class="vp-adm-card-title">سایزها</h2>
                <span class="vp-adm-card-more">افزودن سایز، آن را در «{{ $branch->name }}» هم برای فروش باز می‌کند</span>
            </div>

            @if ($product->variants->isEmpty())
                <p class="vp-adm-empty">هنوز سایزی ندارد، پس در فروشگاه دیده نمی‌شود.</p>
            @else
                <table class="vp-admin-table">
                    <thead><tr><th>سایز</th><th>رنگ</th><th>کد</th><th>قیمت اینجا</th><th>موجودی</th><th>وضعیت</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($product->variants->sortBy('size_value', SORT_NATURAL) as $variant)
                        <tr>
                            <td>{{ fa_number((int) $variant->size_value) }}</td>
                            <td>{{ $variant->display_color }}</td>
                            <td>{{ $variant->sku }}</td>
                            {{-- **The price is a field, not a sentence.**
                                 «چرا نمیشه از پنل ادمین قیمت های قبلیرو ادیت
                                 کرد» — it could, at /admin/pricing, which is
                                 not where somebody repricing this shoe is
                                 standing. Both boxes: the price, and the
                                 struck-through one beside it, which is how a
                                 sale is started and — by emptying it — ended.

                                 Toman in both, like every other price box in
                                 this panel; `OfferPrice` does the conversion
                                 and the before-price check for this screen and
                                 for the pricing screen alike. --}}
                            {{-- `data-label=""` so the phone's card layout does
                                 not add «قیمت اینجا» between this cell's own two
                                 labels. See `partials/admin-scripts.blade.php`. --}}
                            <td data-label="">
                                @if ($variant->offer)
                                    <form class="vp-adm-form vp-adm-price-edit" method="post"
                                          action="{{ route('admin.product.variants.price', [$product, $variant]) }}">
                                        @csrf
                                        <label for="price-{{ $variant->id }}">قیمت (تومان)</label>
                                        <input id="price-{{ $variant->id }}" name="price" inputmode="numeric"
                                               value="{{ fa_number((int) ($variant->offer->price / 10)) }}" required>

                                        <label for="was-{{ $variant->id }}">قیمت قبل از تخفیف</label>
                                        <input id="was-{{ $variant->id }}" name="compare_at_price" inputmode="numeric"
                                               placeholder="خالی یعنی بدون تخفیف"
                                               value="{{ $variant->offer->compare_at_price ? fa_number((int) ($variant->offer->compare_at_price / 10)) : '' }}">

                                        <button type="submit" class="vp-adm-mini">ثبت قیمت</button>
                                    </form>
                                @else
                                    <span class="vp-adm-badge is-cancelled">فروخته نمی‌شود</span>
                                @endif
                            </td>
                            <td>{{ $variant->stock ? fa_number($variant->stock->stock_on_hand) : 'ندارد' }}</td>
                            {{-- **Two switches keep a size off the shop, and this
                                 cell showed one of them.** «بازنشسته کن» in the
                                 next column writes `variants.status`; the وضعیت
                                 select on /admin/pricing writes the price row's
                                 own `branch_offers.status`, and a size whose price
                                 row was switched off was drawn here exactly like a
                                 size on sale — «فعال», with a filled-in price box
                                 beside it — while the site refused to sell it.
                                 That is the half of the fault this screen could
                                 have shown and did not. --}}
                            <td>
                                <span class="vp-adm-badge is-{{ $variant->status === 'active' ? 'delivered' : 'cancelled' }}">
                                    {{ $variant->status === 'active' ? 'فعال' : 'بازنشسته' }}
                                </span>
                                @if ($variant->offer && $variant->offer->status !== 'active')
                                    <span class="vp-adm-badge is-cancelled">قیمت غیرفعال</span>
                                @endif
                            </td>
                            <td>
                                <form method="post" action="{{ route('admin.product.variants.retire', [$product, $variant]) }}">
                                    @csrf
                                    <button type="submit" class="vp-adm-mini is-quiet">{{ $variant->status === 'active' ? 'بازنشسته کن' : 'برگردان' }}</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif

            {{-- **The shoe once, then its sizes.** «برای ما بقی سایزهایی که
                 میخوام ادد کنم پیش فرض اون اطلاعات ثابت کفش که شامل رنگ و قیمت
                 هست بخوره … همه سایز ها ادد میکنم و در نهایت گزینه ثبت رو میزنم».
                 Colour and price are typed once above the list and apply to every
                 size in it; the list takes one row per size with its own count,
                 «+ سایز دیگر» adds a row, and «از … تا …» fills a run of sizes in
                 one go. Nothing is saved until «ثبت همه سایزها», and then all of
                 them are, or none (a size already on this shoe in this colour
                 refuses the list and is named).

                 When the shoe already has sizes, the boxes open with the last
                 one's colour and price, so a size added later costs one number.
                 Without JavaScript the six rows drawn here still post. --}}
            @php
                $last = $product->variants->sortByDesc('id')->first();
                $oldSizes = old('sizes', array_fill(0, 6, ''));
                $oldStocks = old('stocks', []);
            @endphp
            <form class="vp-adm-add-sizes" method="post" action="{{ route('admin.product.variants.store', $product) }}">
                @csrf

                <p class="vp-adm-add-title">افزودن سایز، رنگ و قیمت یک بار، سایزها هر چند تا که بخواهی</p>

                <div class="vp-adm-add-row is-shared">
                    <div class="vp-adm-form">
                        <label for="v-colour">رنگ</label>
                        <input id="v-colour" name="display_color" value="{{ old('display_color', $last?->display_color ?? 'نامشخص') }}" required maxlength="60">
                    </div>
                    <div class="vp-adm-form">
                        <label for="v-family">گروه رنگ</label>
                        <input id="v-family" name="color_family" value="{{ old('color_family', $last?->color_family ?? 'unspecified') }}" required maxlength="60">
                    </div>
                    <div class="vp-adm-form">
                        <label for="v-price">قیمت (تومان)</label>
                        <input id="v-price" name="price" required inputmode="numeric"
                               value="{{ old('price', $last?->offer ? fa_number((int) ($last->offer->price / 10)) : '') }}">
                    </div>
                    <div class="vp-adm-form">
                        <label for="v-compare">قبل از تخفیف</label>
                        <input id="v-compare" name="compare_at_price" inputmode="numeric"
                               value="{{ old('compare_at_price', $last?->offer?->compare_at_price ? fa_number((int) ($last->offer->compare_at_price / 10)) : '') }}">
                    </div>
                    <div class="vp-adm-form">
                        <label for="v-stock-all">موجودی هر سایز</label>
                        <input id="v-stock-all" inputmode="numeric" value="{{ fa_number(1) }}" data-vp-stock-all>
                    </div>
                </div>

                <div class="vp-adm-size-range" data-vp-range hidden>
                    <span>پر کردن سریع:</span>
                    <label for="v-from">از</label>
                    <input id="v-from" class="vp-adm-cell" inputmode="numeric" placeholder="۳۶">
                    <label for="v-to">تا</label>
                    <input id="v-to" class="vp-adm-cell" inputmode="numeric" placeholder="۴۱">
                    <button type="button" class="vp-adm-mini is-quiet" data-vp-range-go>بچین</button>
                </div>

                <ol class="vp-adm-size-list" data-vp-sizes>
                    @foreach ($oldSizes as $i => $size)
                        <li class="vp-adm-size-row">
                            <label>سایز
                                <input class="vp-adm-cell" name="sizes[]" value="{{ $size }}" maxlength="16" inputmode="numeric">
                            </label>
                            <label>موجودی
                                <input class="vp-adm-cell" name="stocks[]" value="{{ $oldStocks[$i] ?? fa_number(1) }}" inputmode="numeric">
                            </label>
                            <button type="button" class="vp-adm-mini is-quiet" data-vp-size-drop aria-label="حذف این ردیف">✕</button>
                        </li>
                    @endforeach
                </ol>

                <div class="vp-adm-size-actions">
                    <button type="button" class="vp-adm-mini is-quiet" data-vp-size-add hidden>+ سایز دیگر</button>
                    <button type="submit" class="vp-adm-apply">ثبت همه سایزها</button>
                </div>
            </form>

            <script>
            (function () {
                var form = document.querySelector('.vp-adm-add-sizes');
                if (!form) return;
                var list = form.querySelector('[data-vp-sizes]');
                var all = form.querySelector('[data-vp-stock-all]');
                var template = list.firstElementChild.cloneNode(true);
                var fa = function (n) { return String(n).replace(/[0-9]/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'[d]; }); };
                var en = function (s) { return String(s).replace(/[۰-۹]/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'.indexOf(d); }).replace(/[٠-٩]/g, function (d) { return '٠١٢٣٤٥٦٧٨٩'.indexOf(d); }); };

                function row(size) {
                    var li = template.cloneNode(true);
                    li.querySelector('[name="sizes[]"]').value = size || '';
                    li.querySelector('[name="stocks[]"]').value = all.value;
                    list.appendChild(li);
                    return li;
                }

                // Rows nobody typed into are dropped from the screen once the
                // script is here; the empty six are only the no-JavaScript case.
                var filled = Array.prototype.filter.call(list.children, function (li) {
                    return li.querySelector('[name="sizes[]"]').value.trim() !== '';
                });
                if (filled.length) {
                    Array.prototype.forEach.call(Array.prototype.slice.call(list.children), function (li) {
                        if (filled.indexOf(li) < 0) li.remove();
                    });
                } else {
                    while (list.children.length > 1) list.lastElementChild.remove();
                }

                form.querySelector('[data-vp-size-add]').hidden = false;
                form.querySelector('[data-vp-range]').hidden = false;

                form.querySelector('[data-vp-size-add]').addEventListener('click', function () {
                    row('').querySelector('[name="sizes[]"]').focus();
                });

                list.addEventListener('click', function (e) {
                    var drop = e.target.closest('[data-vp-size-drop]');
                    if (!drop) return;
                    var li = drop.closest('li');
                    if (list.children.length > 1) { li.remove(); } else { li.querySelector('[name="sizes[]"]').value = ''; }
                });

                // Typing the shared count moves every row still on the old one.
                var previous = all.value;
                all.addEventListener('input', function () {
                    list.querySelectorAll('[name="stocks[]"]').forEach(function (box) {
                        if (box.value === previous) box.value = all.value;
                    });
                    previous = all.value;
                });

                form.querySelector('[data-vp-range-go]').addEventListener('click', function () {
                    var from = parseInt(en(form.querySelector('#v-from').value), 10);
                    var to = parseInt(en(form.querySelector('#v-to').value), 10);
                    if (isNaN(from) || isNaN(to) || to < from || to - from > 30) return;
                    var have = {};
                    list.querySelectorAll('[name="sizes[]"]').forEach(function (box) {
                        var v = en(box.value).trim();
                        if (v === '') { box.closest('li').remove(); } else { have[v] = true; }
                    });
                    for (var s = from; s <= to; s++) { if (!have[s]) row(fa(s)); }
                    if (!list.children.length) row('');
                });
            })();
            </script>
        </section>
    @else
        <section class="vp-adm-card">
            <p class="vp-adm-empty">اول محصول را بساز؛ بعد سایز و عکس اضافه می‌شود.</p>
        </section>
    @endif
</div>
@endsection
