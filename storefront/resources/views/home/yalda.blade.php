{{--
    «کفش‌های یلدایی» — the red and crimson shoes at 10% off, under the
    category tiles on every width. Drawn only while YaldaBand::data() answers,
    which is only while the campaign runs; after 1 Dey it is gone by itself.

    The shop's own materials: the panel and the grid are the home shop band's
    (`vp-homeshop*`), a card is `shop/card` itself, the button is the gold
    every pressable wears. The one thing that is Yalda's is `.vp-yalda`: a
    pomegranate edge and the chip that says what the discount is and until
    when — the colour of the shoes in it, not a new palette for the site.
--}}
@if ($yalda)
<section class="vp-homeshop-area vp-yalda-area" id="vp-yalda" aria-labelledby="vp-yalda-title">
    <div class="container th-container">
        <div class="vp-listing-panel vp-homeshop vp-yalda">
            <div class="vp-homeshop-head">
                <div>
                    <h2 class="vp-homeshop-title" id="vp-yalda-title">کفش‌های یلدایی</h2>
                    <p class="vp-homeshop-sub">کتونی و ونس قرمز و زرشکی</p>
                </div>
                <span class="vp-yalda-chip">٪{{ fa_number(10) }} تخفیف {{ $yalda['ends'] }}</span>
            </div>

            <div class="vp-homeshop-grid">
                @foreach ($yalda['products'] as $product)
                    <div>@include('shop.card')</div>
                @endforeach
            </div>

            <a class="vp-homeshop-go" href="{{ storefront_route('collection', \App\Support\Promo\YaldaBand::COLLECTION) }}">دیدن همهٔ {{ fa_number($yalda['count']) }} کفش یلدایی <i class="fa-solid fa-arrow-left" aria-hidden="true"></i></a>
        </div>
    </div>
</section>
@endif
