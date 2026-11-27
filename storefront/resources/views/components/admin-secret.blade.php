{{--
    A sum of money the panel keeps under stars until it is tapped.

    «اونجایی که قیمت ها زده شده ستاره ای بشه و وقتی روی ستاره میزنیم قیمت
    مشخص بشه» — the order screen is opened on a telephone, in a shop, with
    people around. **This is a screen guard, not access control**: the figure
    is in the page for anybody who can open the page, which is the panel's
    sign-in and permissions' job and is unchanged. What it stops is the figure
    being read off the screen over somebody's shoulder.

    A button, so it is reachable by keyboard and announced; a second tap hides
    it again. Without JavaScript the stars stay — the printed invoice
    (`/admin/orders/{order}/invoice`) still carries every figure.
--}}
<button type="button" class="vp-adm-secret" data-adm-secret aria-pressed="false" aria-label="نمایش مبلغ"><span class="vp-adm-secret-mask" aria-hidden="true">✱✱✱✱✱</span><span class="vp-adm-secret-value">{{ $slot }}</span></button>
