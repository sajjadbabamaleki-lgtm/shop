<?php

namespace Tests\Feature;

use App\Http\Middleware\ServeStoredPageToNewVisitors;
use App\Models\BranchOffer;
use App\Models\Product;
use Database\Seeders\BranchSeeder;
use Database\Seeders\CatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * A first-time visitor and a crawler get a stored catalogue page; everybody
 * with a session gets one built for them; a stored page carries the visitor's
 * own CSRF token; and an edit in the panel reaches the next guest at once.
 */
class PageCacheTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['storefront.page_cache' => true]);

        $this->seed([BranchSeeder::class, CatalogueSeeder::class]);
    }

    private function queriesFor(string $path, ?string &$cacheHeader = null): int
    {
        $count = 0;
        DB::listen(function () use (&$count) {
            $count++;
        });

        $response = $this->get($path)->assertOk();
        $cacheHeader = $response->headers->get('X-Page-Cache');

        return $count;
    }

    public function test_the_second_guest_gets_the_stored_page_for_far_fewer_queries(): void
    {
        $first = $this->queriesFor('/', $header);
        $this->assertSame('miss', $header);

        $second = $this->queriesFor('/', $header);
        $this->assertSame('hit', $header);

        $this->assertLessThan($first / 3, $second, "stored home page still ran {$second} queries against {$first}");
    }

    public function test_a_stored_page_carries_this_visitors_own_token_and_never_the_placeholder(): void
    {
        $this->get('/products/new-balance-530')->assertOk();

        $html = $this->get('/products/new-balance-530')->assertHeader('X-Page-Cache', 'hit')->getContent();

        $this->assertStringNotContainsString('__VP_CSRF_TOKEN__', $html);
        $this->assertStringContainsString('name="_token" value="'.app('session.store')->token().'"', $html);
    }

    public function test_a_visitor_with_a_session_gets_a_page_built_for_them(): void
    {
        $this->get('/')->assertOk();

        $this->withCookie(config('session.cookie'), 'anything')
            ->get('/')->assertOk()->assertHeaderMissing('X-Page-Cache');
    }

    public function test_private_pages_and_unknown_query_strings_are_never_stored(): void
    {
        $this->get('/cart')->assertOk()->assertHeaderMissing('X-Page-Cache');
        $this->get('/products?sort=cheapest')->assertOk()->assertHeaderMissing('X-Page-Cache');
        $this->get('/search?q=nike')->assertOk()->assertHeaderMissing('X-Page-Cache');
    }

    public function test_a_price_changed_in_the_panel_reaches_the_next_guest_at_once(): void
    {
        $this->get('/products/new-balance-530')->assertOk();
        $this->get('/products/new-balance-530')->assertHeader('X-Page-Cache', 'hit');

        $offer = BranchOffer::query()->withoutGlobalScopes()
            ->whereIn('variant_id', Product::where('slug', 'new-balance-530')->firstOrFail()->variants()->withoutGlobalScopes()->pluck('id'))
            ->firstOrFail();
        $offer->forceFill(['price' => $offer->price + 10_000])->save();

        $this->get('/products/new-balance-530')->assertHeader('X-Page-Cache', 'miss');
    }

    public function test_it_can_be_switched_off(): void
    {
        config(['storefront.page_cache' => false]);

        $this->get('/')->assertOk()->assertHeaderMissing('X-Page-Cache');
        $this->get('/')->assertOk()->assertHeaderMissing('X-Page-Cache');
    }

    /**
     * On the database store — which is what the live shop uses — a change
     * deletes the stored pages rather than leaving them behind under an old
     * version for ever.
     */
    public function test_on_the_database_store_a_change_deletes_the_stored_pages(): void
    {
        config(['cache.default' => 'database']);

        $this->get('/')->assertOk();
        $this->get('/faq')->assertOk();

        $stored = fn () => DB::table(config('cache.stores.database.table', 'cache'))
            ->where('key', 'like', '%page-cache:%')->where('key', 'not like', '%page-cache:version')->count();

        $this->assertSame(2, $stored());

        ServeStoredPageToNewVisitors::forget();

        $this->assertSame(0, $stored());
        $this->get('/')->assertHeader('X-Page-Cache', 'miss');
    }
}
