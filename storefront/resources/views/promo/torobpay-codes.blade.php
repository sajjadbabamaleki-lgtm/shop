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
    basket), so the band does not nest a second one. `$twin` is true on the
    home page while the game band is on: above 1200 the same card sits beside
    the game instead (home/dice), and this band steps aside.
--}}
@php($vpTpCodes = \App\Support\Promo\TorobPayCampaign::codes())
@if ($vpTpCodes)
    @php($vpTpInset = $inset ?? false)
    <section @class(['vp-tpcamp-area', 'is-inset' => $vpTpInset, 'has-twin' => $twin ?? false]) aria-labelledby="vp-tpcamp-title">
        @unless ($vpTpInset)<div class="container th-container">@endunless
            @include('promo.torobpay-card', ['codes' => $vpTpCodes, 'titleId' => 'vp-tpcamp-title'])
        @unless ($vpTpInset)</div>@endunless
    </section>

@endif
