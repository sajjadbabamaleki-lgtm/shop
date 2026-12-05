<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\BranchInventory;
use App\Models\BranchOffer;
use App\Models\Brand;
use App\Models\Product;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\BranchSeeder;
use Database\Seeders\CatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * «رنگ‌های دیگر همین کفش»: a shoe's other colourways on its own page, by the
 * same rule ترب's `product_group_id` uses (`ModelGroup`) — the same brand and
 * the same name once the colour is taken off. Two different shoes of one make
 * must not appear there, and the shoe itself must not be shown twice on the
 * page, once among its colours and again among the similar ones.
 */
class OtherColoursShelfTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([BranchSeeder::class, CatalogueSeeder::class]);
        app(TenantContext::class)->set(Branch::central());
    }

    private function aShoe(string $title, string $slug, ?Brand $brand, int $price = 4_000_000): Product
    {
        $product = Product::create([
            'slug' => $slug,
            'title' => $title,
            'short_title' => mb_substr($title, 0, 20),
            'brand_id' => $brand?->id,
            'status' => 'active',
            'published_at' => now()->subMinute(),
        ]);

        $variant = $product->variants()->create([
            'sku' => 'VP-COL-'.strtoupper(substr(md5($slug), 0, 8)),
            'size_value' => '38',
            'size_system' => 'EU',
            'display_color' => 'مشکی',
            'color_family' => 'black',
            'status' => 'active',
        ]);

        BranchOffer::create(['branch_id' => Branch::central()->id, 'variant_id' => $variant->id, 'price' => $price, 'status' => 'active']);
        BranchInventory::create(['branch_id' => Branch::central()->id, 'variant_id' => $variant->id, 'stock_on_hand' => 2, 'stock_reserved' => 0]);

        return $product;
    }

    private function shelf(string $html): ?string
    {
        return preg_match('~رنگ‌های دیگر همین کفش</h2>(.*?)</div>\s*</div>\s*@?~su', $html, $m) ? $m[1] : null;
    }

    public function test_the_other_colours_of_one_shoe_are_on_its_page_and_nothing_else(): void
    {
        $nike = Brand::where('slug', 'nike')->firstOrFail();

        $pink = $this->aShoe('کتونی گلدن گوس رنگ صورتی', 'gg-pink', $nike);
        $this->aShoe('کتونی گلدن گوس رنگ قرمز', 'gg-red', $nike);
        $this->aShoe('کتونی گلدن گوس رنگ نقره‌ای', 'gg-silver', $nike);
        $this->aShoe('صندل مجلسی گلدن گوس رنگ طلایی', 'gg-sandal', $nike);
        $this->aShoe('کتونی گلدن گوس رنگ سفید', 'gg-white-other-brand', null);

        $this->app->forgetInstance(TenantContext::class);

        $html = $this->get('/products/gg-pink')->assertOk()->getContent();
        $shelf = $this->shelf($html);

        $this->assertNotNull($shelf, 'the shelf is drawn when the shoe has other colours');
        $this->assertStringContainsString('/products/gg-red', $shelf);
        $this->assertStringContainsString('/products/gg-silver', $shelf);
        $this->assertStringNotContainsString('/products/gg-pink', $shelf, 'not itself');
        $this->assertStringNotContainsString('gg-sandal', $shelf, 'a different shoe of the same make');
        $this->assertStringNotContainsString('gg-white-other-brand', $shelf, 'the same words under another brand');

        $this->assertSame(substr_count($shelf, '/products/gg-red"'), substr_count($html, '/products/gg-red"'),
            'a colour is not shown again among the similar shoes');
    }

    public function test_a_shoe_with_no_other_colour_has_no_shelf(): void
    {
        $this->aShoe('کتونی تنها رنگ مشکی', 'lonely', null);

        $this->app->forgetInstance(TenantContext::class);

        $this->get('/products/lonely')->assertOk()->assertDontSee('رنگ‌های دیگر همین کفش');
    }
}
