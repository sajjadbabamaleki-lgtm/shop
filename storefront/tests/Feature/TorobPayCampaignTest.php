<?php

namespace Tests\Feature;

use App\Models\BranchInventory;
use App\Models\Product;
use App\Support\Promo\TorobPayCampaign;
use Database\Seeders\BranchSeeder;
use Database\Seeders\CatalogueSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * ترب‌پی's Black Friday codes on the home page and the basket.
 *
 * «کدا باید قابل کپی باشه … فقط رو درگاه قسطی ترب‌پی فعاله». What is held
 * here is when the banner may be drawn — inside ۱–۱۰ آذر in Tehran, and only
 * while ترب‌پی is a configured gateway — that it says the codes are for that
 * gateway alone, that each code carries a copy button, and that a code typed
 * into the shop's own box is answered with where it belongs.
 */
class TorobPayCampaignTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RolesAndPermissionsSeeder::class, BranchSeeder::class, CatalogueSeeder::class]);
        BranchInventory::query()->update(['stock_on_hand' => 10]);

        $this->withTorobPay();
        Carbon::setTestNow(Carbon::parse('2026-11-27 12:00', 'Asia/Tehran'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function withTorobPay(): void
    {
        config()->set('services.payment.driver', 'zarinpal');
        config()->set('services.payment.zarinpal.merchant_id', str_repeat('a', 36));
        config()->set('services.payment.instalments', 'torobpay');
        config()->set('services.payment.torobpay', [
            'base_url' => 'https://cpg.torobpay.test',
            'client_id' => 'torob-id',
            'client_secret' => 'torob-secret',
            'username' => 'torob-merchant',
            'password' => 'torob-password',
            'commission_type' => 0,
        ]);
    }

    public function test_the_home_page_draws_both_codes_with_a_copy_button_and_the_gateway_rule(): void
    {
        $page = $this->get('/')->assertOk();

        $page->assertSee('TP15PUS')->assertSee('TP15YPS');
        $page->assertSee('data-vp-copy="TP15PUS"', false)->assertSee('data-vp-copy="TP15YPS"', false);
        $page->assertSee('فقط روی درگاه پرداخت قسطی ترب‌پی فعال است');
        $page->assertSee('۱٫۵ میلیون تومان');
        $page->assertSee('کد تخفیف ویژه');
        $page->assertSee('از ۱ تا ۱۰ آذر');
        $page->assertSee('کد تخفیف درگاه ترب‌پی');
        $page->assertSee('حداقل سبد خرید ۳ میلیون تومان');
        $page->assertSee('حداقل سبد خرید ۵ میلیون تومان');
    }

    public function test_the_amount_nobody_stated_is_not_printed(): void
    {
        // ترب‌پی's panel card for TP15YPS gives a floor and no amount; one
        // amount on the page is the one they stated.
        // Two cards on the home page (the band, and the copy beside the
        // game), each stating the one amount and leaving the other plain.
        $html = $this->get('/')->getContent();
        $this->assertSame(2, substr_count($html, 'class="vp-tpcamp-off"'));
        $this->assertSame(2, substr_count($html, 'class="vp-tpcamp-off is-plain"'));
    }

    /**
     * «ما مگه بغل اون گیم فضا نداشتیم؟ میذاشتی سمت راست گیم، سمت چپ هم یه
     * متن تبلیغاتی» — above 1200 the codes stand beside the game and the band
     * under the categories steps aside. Which of the two shows is CSS; what
     * is held here is that both are in the page and marked for it.
     */
    public function test_the_codes_and_a_pitch_stand_beside_the_game(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        // Beside the game's card, never inside it: the row holds three
        // frames and the game's own card carries nothing new.
        $this->assertStringContainsString('<div class="vp-dice-row">', $html);
        $this->assertStringContainsString('<div class="vp-dice-card">', $html);
        $this->assertStringNotContainsString('has-campaign', $html);
        $this->assertMatchesRegularExpression('~vp-dice-side is-codes.*?</div>\s*</div>\s*<div class="vp-dice-card">~s', $html);
        $this->assertStringContainsString('vp-dice-side is-codes', $html);
        $this->assertStringContainsString('vp-tpcamp is-side', $html);
        $this->assertStringContainsString('vp-tpcamp-area has-twin', $html);

        // The pitch states the amount and the floor from the config, and
        // counts the days in Tehran: 6 آذر to the end of 10 آذر is five.
        $this->assertStringContainsString('vp-dice-side is-pitch', $html);
        $this->assertStringContainsString('فقط ۵ روز دیگر', $html);
        $this->assertStringContainsString('<b>۱٫۵ میلیون تومان</b> کمتر بپرداز', $html);

        // One copy listener however many cards drew a button.
        $this->assertSame(1, substr_count($html, "closest('[data-vp-copy]')"));
    }

    public function test_the_last_day_says_so_instead_of_counting(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-01 20:00', 'Asia/Tehran'));

        $this->assertSame(1, TorobPayCampaign::daysLeft());
        $this->get('/')->assertSee('امروز آخرین روز است');
    }

    public function test_without_the_game_the_band_does_not_step_aside(): void
    {
        config()->set('storefront.game.enabled', false);

        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringNotContainsString('has-twin', $html);
        $this->assertStringNotContainsString('vp-dice-side', $html);
        $this->assertStringContainsString('data-vp-copy="TP15PUS"', $html);
    }

    public function test_with_no_campaign_the_game_card_is_unchanged(): void
    {
        config()->set('storefront.torobpay_campaign.enabled', false);

        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('<div class="vp-dice-card">', $html);
        $this->assertStringNotContainsString('vp-dice-side', $html);
        $this->assertStringNotContainsString('vp-dice-row', $html);
    }

    public function test_the_basket_carries_the_banner_too(): void
    {
        $variant = Product::where('slug', 'nike-v2k-run')->firstOrFail()->defaultVariant;
        $this->post('/cart', ['variant' => $variant->id]);

        $this->get('/cart')->assertOk()->assertSee('data-vp-copy="TP15PUS"', false);
    }

    public function test_nothing_is_drawn_without_the_torobpay_gateway(): void
    {
        config()->set('services.payment.instalments', 'snapppay');

        $this->get('/')->assertOk()->assertDontSee('vp-tpcamp', false)->assertDontSee('TP15PUS');
    }

    public function test_nothing_is_drawn_outside_one_to_ten_azar_in_tehran(): void
    {
        // 30 آبان, the day before.
        Carbon::setTestNow(Carbon::parse('2026-11-21 23:59', 'Asia/Tehran'));
        $this->assertSame([], TorobPayCampaign::codes());

        // The last minute of ۱۰ آذر is still inside; the next one is not.
        Carbon::setTestNow(Carbon::parse('2026-12-01 23:59', 'Asia/Tehran'));
        $this->assertCount(2, TorobPayCampaign::codes());

        Carbon::setTestNow(Carbon::parse('2026-12-02 00:00:30', 'Asia/Tehran'));
        $this->assertSame([], TorobPayCampaign::codes());
        $this->get('/')->assertOk()->assertDontSee('TP15PUS');
    }

    public function test_the_switch_takes_it_down(): void
    {
        config()->set('storefront.torobpay_campaign.enabled', false);

        $this->get('/')->assertOk()->assertDontSee('TP15PUS');
    }

    public function test_the_code_typed_into_the_basket_says_where_it_belongs(): void
    {
        $variant = Product::where('slug', 'nike-v2k-run')->firstOrFail()->defaultVariant;
        $this->post('/cart', ['variant' => $variant->id]);

        $this->post('/cart/discount', ['code' => ' tp15pus ']);

        $this->get('/checkout')
            ->assertSee('این کد مخصوص درگاه قسطی ترب‌پی است', false)
            ->assertDontSee('شناخته نشد', false);
    }
}
