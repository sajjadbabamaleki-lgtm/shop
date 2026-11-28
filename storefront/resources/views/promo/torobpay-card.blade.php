{{--
    The green card itself — codes, dates, the gateway rule. Drawn by
    promo/torobpay-codes (its own band: the phone, the basket) and by
    home/dice (beside the game, above 1200). `$side` is the narrower copy
    beside the game. `$codes` comes from `TorobPayCampaign::codes()`; the
    caller has already asked whether to draw anything.
--}}
@php($vpTpCodes = $codes)
    <div @class(['vp-tpcamp', 'is-side' => $side ?? false])>
        <div class="vp-tpcamp-top">
            <div class="vp-tpcamp-head">
                <h2 class="vp-tpcamp-title" id="{{ $titleId }}">بلک فرایدی</h2>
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
@include('promo.torobpay-copy-script')
