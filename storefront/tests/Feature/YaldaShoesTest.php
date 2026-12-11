<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Branch;
use App\Models\BranchInventory;
use App\Models\BranchOffer;
use App\Models\Category;
use App\Models\DiscountCode;
use App\Models\PriceCampaignOffer;
use App\Models\Product;
use App\Support\Catalogue\Collections;
use App\Support\Catalogue\PriceCampaign;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\BranchSeeder;
use Database\Seeders\CatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * «کفش‌های یلدایی» (2026-12-11): the red and crimson shoes on a page of their
 * own and 5% off until the end of 1 Dey, after which the prices put
 * themselves back — and the wholesale page and article written the same day.
 */
class YaldaShoesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([BranchSeeder::class, CatalogueSeeder::class]);
        app(TenantContext::class)->set(Branch::central());
        Cache::flush();
    }

    private function aShoe(string $title, string $slug, int $price = 3_000_000, ?int $compare = null): BranchOffer
    {
        $product = Product::create([
            'slug' => $slug, 'title' => $title, 'short_title' => mb_substr($title, 0, 20),
            'status' => 'active', 'published_at' => now()->subMinute(),
        ]);
        $product->categories()->sync([Category::where('slug', 'sneaker')->value('id')]);

        $variant = $product->variants()->create([
            'sku' => 'VP-YLD-'.strtoupper(substr(md5($slug), 0, 8)), 'size_value' => '38', 'size_system' => 'EU',
            'display_color' => 'نامشخص', 'color_family' => 'unspecified', 'status' => 'active',
        ]);

        BranchInventory::create(['branch_id' => Branch::central()->id, 'variant_id' => $variant->id, 'stock_on_hand' => 2, 'stock_reserved' => 0]);

        return BranchOffer::create(['branch_id' => Branch::central()->id, 'variant_id' => $variant->id, 'price' => $price, 'compare_at_price' => $compare, 'status' => 'active']);
    }

    private function start(): array
    {
        return PriceCampaign::start(
            'yalda-1405', 'تخفیف یلدایی', 5, now()->addDays(10),
            Collections::narrow(Product::query(), Collections::ALL['yalda-shoes']['words']),
            Branch::central()->id,
        );
    }

    public function test_the_red_shoes_go_five_percent_down_with_the_old_price_struck_through(): void
    {
        $red = $this->aShoe('کتونی پوما قرمز', 'کتونی-پوما-رنگ-قرمز', 3_150_000);
        $crimson = $this->aShoe('ونس کانورس ساق بلند زرشکی', 'ونس-کانورس-رنگ-زرشکی');
        $white = $this->aShoe('کتونی پوما سفید', 'کتونی-پوما-رنگ-سفید');

        $this->assertSame(['changed' => 2, 'skipped' => 0], $this->start());

        $red->refresh();
        $this->assertSame(2_990_000, $red->price, 'rounded to the nearest thousand Toman');
        $this->assertSame(3_150_000, $red->compare_at_price);
        $this->assertTrue($red->hasActivePromotion());
        $this->assertSame(5, $red->discountPercent());
        $this->assertSame('تخفیف یلدایی', PriceCampaign::labelFor($red));

        $this->assertSame(2_850_000, $crimson->refresh()->price);
        $this->assertSame(3_000_000, $white->refresh()->price);
        $this->assertNull($white->compare_at_price);

        // Run twice, cut once.
        $this->assertSame(['changed' => 0, 'skipped' => 0], $this->start());
        $this->assertSame(2_850_000, $crimson->refresh()->price);
    }

    public function test_a_shoe_already_discounted_is_not_cut_twice(): void
    {
        $sale = $this->aShoe('کتونی قرمز حراجی', 'کتونی-قرمز-حراجی', 2_500_000, 3_000_000);

        $this->assertSame(['changed' => 0, 'skipped' => 1], $this->start());
        $this->assertSame(2_500_000, $sale->refresh()->price);
        $this->assertNull(PriceCampaign::labelFor($sale));
    }

    public function test_when_it_ends_the_prices_go_back_but_not_one_changed_by_hand(): void
    {
        $left = $this->aShoe('کتونی پوما قرمز', 'کتونی-پوما-رنگ-قرمز');
        $edited = $this->aShoe('کتونی پوما زرشکی', 'کتونی-پوما-رنگ-زرشکی');
        $this->start();

        $edited->refresh()->update(['price' => 2_600_000]);

        $this->assertSame(0, PriceCampaign::end(), 'nothing ends before its date');

        $this->travel(11)->days();

        $this->assertSame(1, PriceCampaign::end());

        $left->refresh();
        $this->assertSame(3_000_000, $left->price);
        $this->assertNull($left->compare_at_price);
        $this->assertNull($left->promotion_ends_at);
        $this->assertFalse($left->hasActivePromotion());

        $this->assertSame(2_600_000, $edited->refresh()->price);
        $this->assertSame(0, PriceCampaignOffer::whereNull('restored_at')->count());
        $this->assertSame(0, PriceCampaign::end());
    }

    public function test_the_ending_runs_after_a_page_when_switched_on(): void
    {
        config(['storefront.end_price_campaigns' => true]);
        $shoe = $this->aShoe('کتونی پوما قرمز', 'کتونی-پوما-رنگ-قرمز');
        $this->start();
        $this->travel(11)->days();

        $this->app->forgetInstance(TenantContext::class);
        $this->get('/about')->assertOk();

        $this->assertSame(3_000_000, $shoe->refresh()->price);
    }

    public function test_the_yalda_page_lists_the_red_shoes_and_the_product_page_names_the_discount(): void
    {
        $this->aShoe('کتونی پوما قرمز', 'کتونی-پوما-رنگ-قرمز');
        $this->aShoe('کتونی پوما سفید', 'کتونی-پوما-رنگ-سفید');
        $this->start();

        $this->app->forgetInstance(TenantContext::class);
        $html = $this->get('/collections/yalda-shoes')->assertOk()->getContent();
        $this->assertStringContainsString('<title>خرید کفش یلدایی | ویکی پلاس</title>', $html);
        $this->assertStringContainsString(rawurlencode('کتونی-پوما-رنگ-قرمز'), $html);
        $this->assertStringNotContainsString(rawurlencode('کتونی-پوما-رنگ-سفید'), $html);

        $this->app->forgetInstance(TenantContext::class);
        $this->get('/products/'.rawurlencode('کتونی-پوما-رنگ-قرمز'))->assertOk()->assertSee('تخفیف یلدایی');
    }

    public function test_the_wholesale_page_is_written_for_search(): void
    {
        $this->app->forgetInstance(TenantContext::class);
        $html = $this->get('/wholesale')->assertOk()->getContent();

        $this->assertStringContainsString('<h1 class="vp-shop-title">خرید عمده کفش زنانه</h1>', $html);
        $this->assertStringContainsString('خرید عمده کفش زنانه؛ کتونی، بوت و صندل', $html);
        $this->assertStringContainsString('"FAQPage"', $html);
        $this->assertDoesNotMatchRegularExpression('/تومان|(?<!\p{L})اصل(?!\p{L})/u', strip_tags($html));
    }

    public function test_the_wholesale_article_is_queued_on_an_article_day_and_links_to_the_page(): void
    {
        $article = Article::where('slug', 'راهنمای-خرید-عمده-کفش-زنانه-برای-بوتیک')->firstOrFail();
        $at = $article->published_at->copy()->setTimezone('Asia/Tehran');

        $this->assertContains($at->dayOfWeek, [6, 1, 3]);
        $this->assertSame('10:00', $at->format('H:i'));
        $this->assertContains('/wholesale', array_column($article->shop_links, 'path'));
        $this->assertDoesNotMatchRegularExpression('/تومان|(?<!\p{L})اصل(?!\p{L})/u', $article->body);

        $others = Article::whereKeyNot($article->id)->whereNotNull('published_at')->get()
            ->map(fn (Article $a) => $a->published_at->copy()->setTimezone('Asia/Tehran')->toDateString());
        $this->assertNotContains($at->toDateString(), $others->all());

        $this->app->forgetInstance(TenantContext::class);
        foreach ($article->shop_links as $link) {
            $this->get($link['path'])->assertOk();
        }
    }

    /** A seeded shoe — it has photographs, which the home band asks for — named red. */
    private function aPhotographedRedShoe(): Product
    {
        $product = Product::whereHas('media')->orderBy('id')->firstOrFail();
        $product->update(['title' => $product->title.' قرمز']);

        return $product;
    }

    public function test_the_home_page_carries_a_yalda_tile_and_band_while_the_campaign_runs(): void
    {
        $shoe = $this->aPhotographedRedShoe();
        $this->aShoe('کتونی پوما قرمز', 'کتونی-پوما-رنگ-قرمز');
        $this->start();

        $page = $this->get('/')->assertOk();

        $page->assertSee('vp-category is-yalda', false);
        $page->assertSee('assets/img/category/yalda.jpg', false);
        $page->assertSee('href="'.storefront_route('collection', 'yalda-shoes').'"', false);
        $page->assertSee('id="vp-yalda"', false);
        $page->assertSee('کفش‌های یلدایی');
        $page->assertSee('٪۵ تخفیف تا پایان ۱ دی');
        $page->assertSee($shoe->title);

        // The tile leads the row: it comes before every other section's tile.
        $html = $page->getContent();
        $this->assertLessThan(strpos($html, 'class="vp-category"'), strpos($html, 'vp-category is-yalda'));
    }

    public function test_neither_is_drawn_without_a_campaign_or_after_it_ends(): void
    {
        $this->aPhotographedRedShoe();

        $this->get('/')->assertOk()
            ->assertDontSee('is-yalda', false)
            ->assertDontSee('id="vp-yalda"', false);

        $this->aShoe('کتونی پوما قرمز', 'کتونی-پوما-رنگ-قرمز');
        $this->start();
        $this->get('/')->assertSee('id="vp-yalda"', false);

        $this->travel(11)->days();
        $this->get('/')->assertOk()
            ->assertDontSee('is-yalda', false)
            ->assertDontSee('id="vp-yalda"', false);

        PriceCampaign::end();
        $this->travelBack();
        $this->get('/')->assertOk()->assertDontSee('id="vp-yalda"', false);
    }

    private function aDicePrize(): void
    {
        DiscountCode::create([
            'code' => 'DICE-YALDA1', 'description' => 'جایزه تاس شانس', 'type' => 'percent', 'value' => 500,
            'branch_id' => Branch::central()->id, 'min_subtotal' => 0, 'starts_at' => now()->subMinute(),
            'ends_at' => now()->addDay(), 'usage_limit' => 1, 'usage_limit_per_customer' => 1, 'is_active' => true,
        ]);
    }

    public function test_a_dice_prize_does_not_reach_a_yalda_shoe(): void
    {
        $red = $this->aShoe('کتونی پوما قرمز', 'کتونی-پوما-رنگ-قرمز', 3_150_000);
        $this->start();
        $this->aDicePrize();

        $this->post('/cart', ['variant' => $red->variant_id]);
        $this->post('/cart/discount', ['code' => 'DICE-YALDA1']);

        $discount = $this->get('/checkout')->assertOk()
            ->assertSee('کد تاس شانس روی کفش‌های یلدایی که خودشان تخفیف دارند اعمال نمی‌شود.')
            ->viewData('discount');

        $this->assertSame(0, $discount['amount']);
    }

    public function test_beside_another_shoe_the_prize_takes_only_that_shoe(): void
    {
        $red = $this->aShoe('کتونی پوما قرمز', 'کتونی-پوما-رنگ-قرمز', 3_150_000);
        $white = $this->aShoe('کتونی پوما سفید', 'کتونی-پوما-رنگ-سفید', 2_000_000);
        $this->start();
        $this->aDicePrize();

        $this->post('/cart', ['variant' => $red->variant_id]);
        $this->post('/cart', ['variant' => $white->variant_id]);
        $this->post('/cart/discount', ['code' => 'DICE-YALDA1']);

        $discount = $this->get('/cart')->assertOk()->viewData('discount');

        $this->assertNull($discount['problem']);
        $this->assertSame(2_000_000, $discount['eligible'], 'the white shoe only');
        $this->assertSame(100_000, $discount['amount']);
    }

    public function test_a_shop_code_still_reaches_a_yalda_shoe(): void
    {
        $red = $this->aShoe('کتونی پوما قرمز', 'کتونی-پوما-رنگ-قرمز', 3_150_000);
        $this->start();
        DiscountCode::create([
            'code' => 'NOWRUZ', 'type' => 'percent', 'value' => 500, 'branch_id' => Branch::central()->id,
            'min_subtotal' => 0, 'is_active' => true,
        ]);

        $this->post('/cart', ['variant' => $red->variant_id]);
        $this->post('/cart/discount', ['code' => 'NOWRUZ']);

        $this->assertGreaterThan(0, $this->get('/cart')->viewData('discount')['amount']);
    }
}
