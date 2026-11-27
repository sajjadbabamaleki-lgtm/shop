{{--
    ترب‌پی's Black Friday codes — hand-owned.

    Drawn only while `TorobPayCampaign::codes()` returns something: switched
    on, inside ۱–۱۰ آذر in Tehran, and ترب‌پی configured as a gateway. See
    config/storefront.php for why each of the three is a condition.

    Each code is printed as text a person can select *and* behind a button that
    copies it, because the button needs a script and a clipboard permission and
    the text needs neither. The code is a `dir="ltr"` span — not `<code>`, which the RTL Bootstrap
    draws reversed — so a Latin string inside an
    RTL line is not reordered when it is selected by hand.

    `$inset` is true where the page already supplies the container (the
    basket), so the band does not nest a second one.
--}}
@php($vpTpCodes = \App\Support\Promo\TorobPayCampaign::codes())
@if ($vpTpCodes)
    @php($vpTpInset = $inset ?? false)
    <section @class(['vp-tpcamp-area', 'is-inset' => $vpTpInset]) aria-labelledby="vp-tpcamp-title">
        @unless ($vpTpInset)<div class="container th-container">@endunless
            <div class="vp-tpcamp">
                <div class="vp-tpcamp-top">
                    <div class="vp-tpcamp-head">
                        <h2 class="vp-tpcamp-title" id="vp-tpcamp-title">بلک فرایدی</h2>
                        <p class="vp-tpcamp-sub">تخفیف خرید قسطی با ترب‌پی</p>
                        <span class="vp-tpcamp-date">از {{ \App\Support\Promo\TorobPayCampaign::dates() }}</span>
                    </div>
                    {{-- Drawn here, not their artwork: a lime tag in the shape of theirs. --}}
                    <div class="vp-tpcamp-badge" aria-hidden="true"><span>BLACK<br>FRIDAY</span></div>
                </div>
                <p class="vp-tpcamp-only">فقط روی درگاه پرداخت قسطی ترب‌پی فعال است</p>
                <ul class="vp-tpcamp-codes">
                    @foreach ($vpTpCodes as $vpTpCode)
                        <li class="vp-tpcamp-code">
                            @if ($vpTpCode['off_toman'])
                                <span class="vp-tpcamp-off">{{ fa_number($vpTpCode['off_toman'] / 1000000) }} میلیون تومان</span>
                            @else
                                <span class="vp-tpcamp-off is-plain">کد تخفیف ویژه</span>
                            @endif
                            <span class="vp-tpcamp-row">
                                <span class="vp-tpcamp-label">کد تخفیف درگاه ترب‌پی</span>
                                <span class="vp-tpcamp-text" dir="ltr">{{ $vpTpCode['code'] }}</span>
                                <button type="button" class="vp-tpcamp-copy" data-vp-copy="{{ $vpTpCode['code'] }}"
                                        aria-label="کپی کد {{ $vpTpCode['code'] }}">کپی</button>
                            </span>
                            <span class="vp-tpcamp-min">حداقل سبد خرید {{ fa_number($vpTpCode['min_toman'] / 1000000) }} میلیون تومان</span>
                        </li>
                    @endforeach
                </ul>
                <p class="vp-tpcamp-how">کد را هنگام پرداخت قسطی، در صفحهٔ پرداخت ترب‌پی وارد کنید. در کادر کد تخفیف سبد خرید پذیرفته نمی‌شود.</p>
            </div>
        @unless ($vpTpInset)</div>@endunless
    </section>
    @once
        <script>
            (function () {
                function done(button, said) {
                    var was = button.getAttribute('data-vp-was') || button.textContent;
                    button.setAttribute('data-vp-was', was);
                    button.textContent = said;
                    button.classList.toggle('is-done', said === 'کپی شد');
                    clearTimeout(button._vpTimer);
                    button._vpTimer = setTimeout(function () {
                        button.textContent = was;
                        button.classList.remove('is-done');
                    }, 2000);
                }

                function fallback(text) {
                    var box = document.createElement('textarea');
                    box.value = text;
                    box.setAttribute('readonly', '');
                    box.style.position = 'fixed';
                    box.style.opacity = '0';
                    document.body.appendChild(box);
                    box.select();
                    var ok = false;
                    try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
                    document.body.removeChild(box);
                    return ok;
                }

                document.addEventListener('click', function (event) {
                    var button = event.target.closest ? event.target.closest('[data-vp-copy]') : null;
                    if (!button) return;
                    var text = button.getAttribute('data-vp-copy');
                    if (navigator.clipboard && window.isSecureContext) {
                        navigator.clipboard.writeText(text).then(
                            function () { done(button, 'کپی شد'); },
                            function () { done(button, fallback(text) ? 'کپی شد' : 'کد را انتخاب کنید'); }
                        );
                    } else {
                        done(button, fallback(text) ? 'کپی شد' : 'کد را انتخاب کنید');
                    }
                });
            })();
        </script>
    @endonce
@endif
