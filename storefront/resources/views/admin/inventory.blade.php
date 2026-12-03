@extends('layouts.admin')

@section('title', 'موجودی')

{{--
    Counting the shelf.

    The box asks what is actually there, not what to add or subtract. The
    difference becomes a movement in the ledger with a reason, so stock is
    always the sum of its own history — «چهار جفت کجا رفت» has an answer.

    Reserved units are shown but not editable: they belong to orders, and the
    only things that may move them are the checkout and the order screen.

    On a phone every row becomes a card and each cell is labelled from its own
    column heading — the shell's script does it. That is what makes the three
    boxes somebody types into («شمارش», «حد هشدار», «توضیح») reachable at 390px
    at all; before it they were the seventh, eighth and ninth columns of a
    table scrolling sideways inside a panel, which nothing failed on.
--}}

@section('content')
<div class="vp-adm-head">
    <p class="vp-adm-sub">{{ $branch->name }}، عدد «شمارش» یعنی الان چند تا روی قفسه هست</p>

    <div class="vp-adm-head-side">
        <form class="vp-adm-filters" method="get" action="{{ route('admin.inventory') }}" role="search">
            <label class="visually-hidden" for="vp-inv-q">جست‌وجو</label>
            <input id="vp-inv-q" class="vp-adm-search" type="search" name="q" value="{{ $q }}" placeholder="نام کالا یا کد">
            <button type="submit" class="vp-adm-apply">جست‌وجو</button>
            @if ($q !== '')
                <a class="vp-adm-clear" href="{{ route('admin.inventory') }}">پاک کردن</a>
            @endif
        </form>
    </div>
</div>

@if ($products->isEmpty())
    <section class="vp-adm-card">
        <p class="vp-adm-empty">
            @if ($q === '')
                هنوز کالایی برای این شعبه باز نشده.
            @else
                چیزی با این نام یا کد پیدا نشد.
            @endif
        </p>
    </section>
@else
    @foreach ($products as $product)
        @php($sizes = $product->variants->filter(fn ($v) => $v->stock !== null))
        {{-- One card per shoe. «باید خود کفش هم اونجا عکسش باشه و قابلیت
             کلیک کردن روش که به سایت بره» — the photograph opens the shoe on
             the shop in a new tab, the same as the order screen's, because
             two colourways of this catalogue often carry the same title and
             only the picture says which shelf is which. The title opens the
             panel's own edit screen, so neither way is lost. --}}
        <section class="vp-adm-card vp-inv-shoe" id="vp-inv-{{ $product->id }}">
            <div class="vp-inv-head">
                <a class="vp-adm-line-card vp-inv-shot" href="{{ $branch->isCentral() ? route('product', $product) : route('branch.product', ['branch' => $branch->slug, 'product' => $product]) }}"
                   target="_blank" rel="noopener" title="دیدن این کفش در فروشگاه">
                    @if ($shot = $product->primaryMedia())
                        <img src="{{ photo_thumb($shot->path) }}" alt="{{ $product->title }}" loading="lazy">
                    @else
                        <span class="vp-adm-line-noshot">بدون عکس</span>
                    @endif
                    <span class="vp-adm-line-go">در فروشگاه ↗</span>
                </a>

                <div class="vp-inv-name">
                    <a class="vp-adm-card-title" href="{{ route('admin.product.edit', $product) }}">{{ $product->displayName() }}</a>
                    <span class="vp-adm-sub">
                        {{ fa_number($sizes->count()) }} سایز،
                        {{ fa_number($sizes->sum(fn ($v) => $v->stock->sellable_stock)) }} عدد قابل فروش
                        @if ($product->status !== 'active')
                            ، <span class="vp-adm-badge is-cancelled">غیرفعال</span>
                        @endif
                    </span>
                </div>

                {{-- **تغییرات گروهی** — every size of this shoe, up or down by
                     one number. «تا لازم نباشه تک به تک افزایش کنم». A text box
                     and not `type="number"`: this panel is typed in Persian
                     digits and a number input refuses «۲۰» with no message.
                     The count on the button is the rows that will be written. --}}
                <form class="vp-inv-bulk" method="post"
                      action="{{ route('admin.inventory.bulk', ['q' => $q, 'page' => $products->currentPage()]) }}">
                    @csrf
                    <input type="hidden" name="product" value="{{ $product->id }}">
                    <span class="vp-inv-bulk-title">تغییرات گروهی روی همهٔ سایزها</span>
                    <label class="visually-hidden" for="vp-inv-dir-{{ $product->id }}">جهت</label>
                    <select id="vp-inv-dir-{{ $product->id }}" name="direction">
                        <option value="up">افزایش</option>
                        <option value="down">کاهش</option>
                    </select>
                    <label class="visually-hidden" for="vp-inv-amount-{{ $product->id }}">تعداد</label>
                    <input id="vp-inv-amount-{{ $product->id }}" class="vp-adm-cell" name="amount" value="{{ fa_number(20) }}"
                           required inputmode="numeric" maxlength="4" aria-describedby="vp-inv-unit-{{ $product->id }}">
                    <span id="vp-inv-unit-{{ $product->id }}">عدد</span>
                    <button type="submit" class="vp-adm-apply">اعمال روی {{ fa_number($sizes->count()) }} سایز</button>
                </form>
            </div>

            <table class="vp-admin-table">
                <thead>
                    <tr><th>سایز</th><th>کد</th><th>رزرو</th><th>قابل فروش</th><th>شمارش</th><th>حد هشدار</th><th>توضیح</th><th></th></tr>
                </thead>
                <tbody>
                @foreach ($sizes as $variant)
                    @php($row = $variant->stock)
                    <tr>
                        <td>{{ fa_number((int) $variant->size_value) }}</td>
                        <td><bdi dir="ltr">{{ $variant->sku }}</bdi></td>
                        <td>{{ fa_number($row->stock_reserved) }}</td>
                        <td>
                            @if ($row->low_stock_threshold > 0 && $row->sellable_stock <= $row->low_stock_threshold)
                                <span class="vp-adm-badge is-low">{{ fa_number($row->sellable_stock) }}</span>
                            @else
                                {{ fa_number($row->sellable_stock) }}
                            @endif
                        </td>
                        {{-- The `<form>` is not allowed as a child of `<tr>`: the parser
                             leaves it and its hidden input among the cells as siblings.
                             That is why the labelling script walks `row.cells` and not
                             `row.children` — see AdminResponsiveTest. --}}
                        <form method="post" action="{{ route('admin.inventory.update', ['q' => $q, 'page' => $products->currentPage()]) }}">
                            @csrf
                            <input type="hidden" name="inventory" value="{{ $row->id }}">
                            <td><input class="vp-adm-cell" type="number" name="counted" value="{{ $row->stock_on_hand }}" min="{{ $row->stock_reserved }}"></td>
                            <td><input class="vp-adm-cell" type="number" name="low_stock_threshold" value="{{ $row->low_stock_threshold }}" min="0"></td>
                            <td><input class="vp-adm-cell is-text" type="text" name="note" maxlength="200" placeholder="مثلاً: شمارش انبار"></td>
                            <td><button type="submit" class="vp-adm-mini">ثبت</button></td>
                        </form>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </section>
    @endforeach

    <div class="vp-adm-pager">{{ $products->links('pagination.vikyplus') }}</div>
@endif
@endsection
