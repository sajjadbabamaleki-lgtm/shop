<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Product;
use App\Models\Variant;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\BranchSeeder;
use Database\Seeders\CatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * اسنپ‌پی's hand-built product feed: the field list from their academy page,
 * prices in Toman, at a fixed GET link that starts no session.
 */
class SnappPayFeedTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/feeds/snapppay.json';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([BranchSeeder::class, CatalogueSeeder::class]);
    }

    public function test_every_listed_product_arrives_in_their_field_names(): void
    {
        $rows = $this->get(self::URL)->assertOk()->assertHeader('Content-Type', 'application/json; charset=utf-8')->json();

        $this->assertIsArray($rows);
        $this->assertNotEmpty($rows);

        foreach ($rows as $row) {
            foreach (['id', 'title', 'subtitle', 'link', 'image_link', 'availability', 'regular_price', 'sale_price', 'category', 'brand', 'description', 'GTIN'] as $field) {
                $this->assertArrayHasKey($field, $row, "a row lacks {$field}");
            }
            $this->assertContains($row['availability'], ['in stock', 'out of stock']);
            $this->assertIsArray($row['image_link']);
            $this->assertIsArray($row['description']);
            $this->assertGreaterThanOrEqual($row['sale_price'], $row['regular_price']);
        }

        app(TenantContext::class)->set(Branch::central());
        $this->assertEqualsCanonicalizing(
            Product::query()->listable()->pluck('id')->map(fn ($id) => (string) $id)->all(),
            array_column($rows, 'id'),
        );
    }

    public function test_prices_are_toman_and_links_are_the_product_pages(): void
    {
        $row = $this->get(self::URL)->json()[0];

        app(TenantContext::class)->set(Branch::central());
        $product = Product::with('variants.offer')->findOrFail((int) $row['id']);
        $cheapest = $product->variants->filter(fn (Variant $v) => $v->isListed())->map->offer->filter()->min('price');

        $this->assertSame(intdiv($cheapest, 10), $row['sale_price']);
        $this->assertStringEndsWith('/products/'.$product->slug, $row['link']);
        $this->get(parse_url($row['link'], PHP_URL_PATH))->assertOk();
    }

    public function test_a_product_with_nothing_left_on_the_shelf_says_so(): void
    {
        app(TenantContext::class)->set(Branch::central());
        $product = Product::query()->listable()->with('variants.stock')->firstOrFail();
        foreach ($product->variants as $variant) {
            $variant->stock?->forceFill(['stock_on_hand' => $variant->stock->stock_reserved])->save();
        }
        app()->forgetInstance(TenantContext::class);

        $row = collect($this->get(self::URL)->json())->firstWhere('id', (string) $product->id);

        $this->assertNotNull($row, 'a sold-out shoe left the feed; it should stay with out of stock');
        $this->assertSame('out of stock', $row['availability']);
        $this->assertSame([], $row['size']);
    }

    public function test_it_starts_no_session(): void
    {
        $route = app('router')->getRoutes()->getByName('snapppay.feed');

        $this->assertNotContains('web', $route->gatherMiddleware());
        $this->get(self::URL)->assertCookieMissing(config('session.cookie'));
    }
}
