<?php

namespace Tests\Feature;

use App\Models\Product;
use Database\Seeders\BranchSeeder;
use Database\Seeders\CatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * ایمالز's feed: the request and answer of their official WordPress plugin,
 * served at the same path, so Emalls can read this shop as a WordPress one.
 */
class EmallsFeedTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/wp-json/emalls_ext/v1/products';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([BranchSeeder::class, CatalogueSeeder::class]);
    }

    public function test_a_token_emalls_vouches_for_gets_the_catalogue_in_their_shape(): void
    {
        Http::fake(['emalls.ir/*' => Http::response(['success' => true, 'message' => 'the token is valid'])]);

        $body = $this->postJson(self::URL, ['token' => 'abc', 'page' => 1, 'limit' => 100])
            ->assertOk()
            ->json();

        $this->assertSame(Product::query()->count(), $body['count']);
        $this->assertSame(1, $body['max_pages']);
        $this->assertSame('1.4.0', $body['Version']);

        $row = $body['products'][0];
        foreach (['title', 'subtitle', 'page_unique', 'current_price', 'old_price', 'availability', 'image_links', 'image_link', 'category_name', 'page_url', 'short_desc', 'spec', 'date_added', 'date_updated', 'product_type', 'registry', 'guarantee'] as $field) {
            $this->assertArrayHasKey($field, $row, "the feed row lacks {$field}");
        }

        $product = Product::with('variants.offer')->findOrFail($row['page_unique']);
        $cheapest = $product->variants->map->offer->filter()->min('price');
        $this->assertSame(intdiv($cheapest, 10), $row['current_price'], 'prices are not Toman');
        $this->assertContains($row['availability'], ['instock', 'outofstock']);

        Http::assertSent(fn ($r) => $r->url() === 'https://emalls.ir/swservice/wp_plugin.ashx' && $r['token'] === 'abc');
    }

    public function test_a_token_emalls_refuses_is_refused(): void
    {
        Http::fake(['emalls.ir/*' => Http::response(['success' => false, 'message' => 'invalid'])]);

        $this->postJson(self::URL, ['token' => 'nope'])->assertStatus(401)->assertJson(['Error' => 'Invalid token']);
        $this->postJson(self::URL, [])->assertStatus(401);
    }

    public function test_when_emalls_cannot_be_reached_the_feed_is_served_as_their_plugin_does(): void
    {
        Http::fake(fn () => throw new ConnectionException('down'));

        $this->postJson(self::URL, ['token' => 'abc'])->assertOk();
    }

    public function test_it_needs_no_csrf_token_and_no_session(): void
    {
        $route = app('router')->getRoutes()->getByName('emalls.products');

        $this->assertNotContains('web', $route->gatherMiddleware());
    }
}
