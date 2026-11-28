{{--
    The promotional text beside the game, on the side the codes are not.
    «سمت چپ هم یه متن تبلیغاتی درباره بلک فرایدی مینوشتی».

    Every figure in it is read from the campaign's config, never typed here:
    the amount and the floor are the first code that states an amount, and the
    days are counted from the end date in Tehran. A sentence promising a
    discount the shop was not given would be the one wrong thing this text
    could do.
--}}
@php($vpTpLead = collect($codes)->first(fn ($c) => $c['off_toman']))
@php($vpTpDays = \App\Support\Promo\TorobPayCampaign::daysLeft())
<div class="vp-pitch">
    <p class="vp-pitch-eyebrow">بلک فرایدی ویکی پلاس</p>
    <p class="vp-pitch-title">کفش و کیفی که دلت می‌خواد،<br>حالا قسطی و ارزان‌تر</p>
    @if ($vpTpLead)
        <p class="vp-pitch-say">
            با درگاه قسطی ترب‌پی بخر و با کد <bdi dir="ltr" class="vp-pitch-code">{{ $vpTpLead['code'] }}</bdi>
            <b>{{ fa_number($vpTpLead['off_toman'] / 1000000) }} میلیون تومان</b> کمتر بپرداز؛
            برای سبدهای بالای {{ fa_number($vpTpLead['min_toman'] / 1000000) }} میلیون تومان.
        </p>
    @endif
    <p class="vp-pitch-clock">
        @if ($vpTpDays <= 1)
            امروز آخرین روز است
        @else
            فقط {{ fa_number($vpTpDays) }} روز دیگر · تا {{ \Illuminate\Support\Str::after(\App\Support\Promo\TorobPayCampaign::dates(), 'تا ') }}
        @endif
    </p>
    <a class="vp-pitch-go" href="{{ storefront_route('shop') }}">دیدن محصولات</a>
</div>
