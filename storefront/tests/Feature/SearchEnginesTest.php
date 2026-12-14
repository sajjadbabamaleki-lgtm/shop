<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductComment;
use Database\Seeders\BranchSeeder;
use Database\Seeders\CatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * What every storefront page tells a search engine about itself.
 *
 * Until December only a product page had a title of its own; every other page
 * was «VikyPlus» in a search result, with no canonical and no Open Graph, and
 * the app answering on three hosts meant three copies of each. These are the
 * fields `App\Support\Seo\PageHead` and `PageFacts` write, asserted as fields,
 * because no check that counts pixels can see a single one of them.
 */
class SearchEnginesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([BranchSeeder::class, CatalogueSeeder::class]);
    }

    private function page(string $path): string
    {
        return $this->get($path)->assertOk()->getContent();
    }

    private function canonical(string $html): ?string
    {
        return preg_match('~<link rel="canonical" href="([^"]*)">~', $html, $m) ? html_entity_decode($m[1]) : null;
    }

    private function title(string $html): string
    {
        preg_match('~<title>(.*?)</title>~s', $html, $m);

        return html_entity_decode($m[1] ?? '');
    }

    /** @return list<array<string, mixed>> */
    private function blocks(string $html): array
    {
        preg_match_all('~<script type="application/ld\+json">\s*(.*?)\s*</script>~s', $html, $m);

        return array_map(fn ($json) => json_decode($json, true), $m[1]);
    }

    /** @return array<string, mixed>|null */
    private function block(string $html, string $type): ?array
    {
        foreach ($this->blocks($html) as $block) {
            if (($block['@type'] ?? null) === $type) {
                return $block;
            }
        }

        return null;
    }

    public function test_every_central_page_is_indexed_under_one_host(): void
    {
        config(['storefront.seo.canonical_root' => 'https://vikyplus.ir']);

        $html = $this->page('/products?sort=cheapest&page=2');

        $this->assertSame('https://vikyplus.ir/products?page=2', $this->canonical($html));
        $this->assertStringContainsString('<meta property="og:url" content="https://vikyplus.ir/products?page=2">', $html);

        $product = Product::where('slug', 'new-balance-530')->firstOrFail();
        $this->assertSame(
            'https://vikyplus.ir/products/new-balance-530',
            $this->canonical($this->page('/products/'.$product->slug)),
        );
    }

    public function test_a_franchise_keeps_its_own_address(): void
    {
        config(['storefront.seo.canonical_root' => 'https://vikyplus.ir']);

        Branch::factory()->create(['slug' => 'shiraz', 'name' => 'ویکی پلاس شیراز']);

        $this->assertSame('http://localhost/shiraz', $this->canonical($this->page('/shiraz')));
    }

    public function test_the_listing_keeps_the_page_and_one_brand_and_nothing_else(): void
    {
        $this->assertSame(url('/products'), $this->canonical($this->page('/products?sort=dearest&size=38&page=1')));
    }

    public function test_a_search_result_is_not_indexed(): void
    {
        $html = $this->page('/search?q=nike');

        $this->assertStringContainsString('<meta name="robots" content="noindex,follow">', $html);
        $this->assertNull($this->canonical($html), 'A noindexed page must not name an address to index.');
    }

    public function test_the_private_pages_are_not_indexed(): void
    {
        foreach (['/cart', '/orders', '/account/enter'] as $path) {
            $response = $this->get($path);

            if ($response->status() !== 200) {
                continue;
            }

            $this->assertStringContainsString('content="noindex,follow"', $response->getContent(), $path);
        }

        $this->assertStringContainsString('<meta name="robots" content="noindex,follow">', $this->page('/cart'));
    }

    public function test_a_category_names_itself_and_uses_its_own_seo_fields(): void
    {
        $category = Category::query()->where('is_active', true)->orderBy('position')->firstOrFail();

        $html = $this->page('/categories/'.$category->slug);
        $this->assertSame($category->name.' | ویکی پلاس', $this->title($html));
        $this->assertSame('CollectionPage', $this->block($html, 'CollectionPage')['@type'] ?? null);
        $this->assertSame(
            url('/categories/'.$category->slug),
            last($this->block($html, 'BreadcrumbList')['itemListElement'])['item'],
        );

        $category->forceFill(['seo_title' => 'خرید کتونی زنانه', 'seo_description' => 'جمله‌ای برای نتیجه جست‌وجو.'])->save();

        $html = $this->page('/categories/'.$category->slug);
        $this->assertSame('خرید کتونی زنانه | ویکی پلاس', $this->title($html));
        $this->assertStringContainsString('<meta name="description" content="جمله‌ای برای نتیجه جست‌وجو.">', $html);
    }

    public function test_the_home_page_says_who_the_shop_is_and_how_to_search_it(): void
    {
        $html = $this->page('/');

        $this->assertSame(config('storefront.seo.home_title'), $this->title($html));
        $this->assertStringContainsString('<meta name="description" content="'.e(config('storefront.seo.home_description')).'">', $html);
        $this->assertSame('OnlineStore', $this->block($html, 'OnlineStore')['@type'] ?? null);
        $this->assertStringContainsString('<meta name="google-site-verification" content="'.config('storefront.seo.google_verification').'">', $html);
        // eNamad's renewal checks the meta tag or the file; both are here.
        $this->assertStringContainsString('<meta name="enamad" content="243183592">', $html);
        $this->assertFileExists(public_path('243183592.txt'));
        $this->assertStringContainsString(
            '/search?q={search_term_string}',
            $this->block($html, 'WebSite')['potentialAction']['target']['urlTemplate'] ?? '',
        );
    }

    public function test_the_faq_page_carries_its_questions(): void
    {
        $faq = $this->block($this->page('/faq'), 'FAQPage');

        $this->assertNotNull($faq);
        $this->assertGreaterThanOrEqual(5, count($faq['mainEntity']));
        $this->assertSame('هزینه ارسال چقدر است؟', $faq['mainEntity'][0]['name']);
        $this->assertNotSame('', $faq['mainEntity'][0]['acceptedAnswer']['text']);
    }

    public function test_a_product_page_carries_its_trail(): void
    {
        $html = $this->page('/products/new-balance-530');

        $trail = $this->block($html, 'BreadcrumbList')['itemListElement'] ?? [];

        $this->assertSame('ویکی پلاس', $trail[0]['name'] ?? null);
        $this->assertSame(url('/products/new-balance-530'), last($trail)['item']);
        $this->assertStringContainsString('<meta property="og:type" content="product">', $html);
    }

    /**
     * Five colourways called «کتونی نایک وومرو» were five pages with one title.
     */
    public function test_a_colourway_is_named_with_its_colour_when_the_title_lacks_it(): void
    {
        $product = Product::with('variants')->where('slug', 'new-balance-530')->firstOrFail();
        $colour = 'مشکی';

        $product->variants()->update(['display_color' => $colour]);
        $product->forceFill(['title' => 'کتونی نیوبالانس'])->save();

        $this->assertSame('کتونی نیوبالانس '.$colour.' | ویکی پلاس', $this->title($this->page('/products/new-balance-530')));

        $product->forceFill(['title' => 'کتونی نیوبالانس رنگ '.$colour])->save();

        $this->assertSame('کتونی نیوبالانس '.$colour.' | ویکی پلاس', $this->title($this->page('/products/new-balance-530')));
    }

    /**
     * «کفش نایک» is searched for; `?brand=nike` is not an answer a search
     * engine gives. A brand has a page of its own, both addresses name it as
     * the one to index, and the sitemap lists it.
     */
    public function test_a_brand_has_a_page_of_its_own(): void
    {
        $brand = Brand::where('slug', 'nike')->firstOrFail();

        $html = $this->page('/brands/nike');

        $this->assertStringStartsWith('خرید کفش '.$brand->name, $this->title($html));
        $this->assertSame(url('/brands/nike'), $this->canonical($html));
        $this->assertSame(url('/brands/nike'), $this->canonical($this->page('/products?brand=nike&sort=dearest')));
        $this->assertSame(url('/brands/nike'), last($this->block($html, 'BreadcrumbList')['itemListElement'])['item']);

        $this->get('/sitemap.xml')->assertOk()->assertSee('<loc>'.url('/brands/nike').'</loc>', false);
        $this->get('/brands/no-such-brand')->assertNotFound();
    }

    /**
     * An imported shoe's sizes say «نامشخص» and its colour is in its slug.
     * «رنگ نامشخص» must never reach a title; the slug's colour should.
     */
    public function test_an_unknown_colour_is_never_named_and_the_slug_supplies_one(): void
    {
        $product = Product::with('variants')->where('slug', 'new-balance-530')->firstOrFail();
        $product->variants()->update(['display_color' => 'نامشخص']);
        $product->forceFill(['title' => 'کتونی نیوبالانس'])->save();

        $this->assertSame('کتونی نیوبالانس | ویکی پلاس', $this->title($this->page('/products/new-balance-530')));

        $product->forceFill(['slug' => 'کتونی-نیوبالانس-New-balance-530-رنگ-قهوه-ای'])->save();

        $this->assertSame(
            'کتونی نیوبالانس قهوه ای | ویکی پلاس',
            $this->title($this->page('/products/'.rawurlencode('کتونی-نیوبالانس-New-balance-530-رنگ-قهوه-ای'))),
        );
    }

    /**
     * The shop's own words about a brand or a section are on the page itself,
     * under the grid — and only on its own first page.
     */
    public function test_a_brand_and_a_section_carry_their_own_words_under_the_grid(): void
    {
        Brand::where('slug', 'nike')->update(['description' => 'متن دربارهٔ نایک برای صفحه.']);

        $this->get('/brands/nike')
            ->assertSeeInOrder(['vp-shop-grid', 'دربارهٔ کفش نایک', 'متن دربارهٔ نایک برای صفحه.'], false);
        $this->get('/brands/nike?page=2')->assertDontSee('vp-shop-about', false);

        $category = Category::where('is_active', true)->orderBy('position')->firstOrFail();
        $category->forceFill(['seo_description' => 'متن دسته برای صفحه.'])->save();

        $this->get('/categories/'.$category->slug)->assertSee('متن دسته برای صفحه.');
        $this->get('/categories/'.$category->slug.'?sort=cheapest')->assertSee('متن دسته برای صفحه.');
        // The whole listing has no words of its own; what it does carry is
        // the links to the search pages (Collections), which is a <nav>.
        $this->get('/products')->assertDontSee('<section class="vp-shop-about">', false);
    }

    /**
     * Stars beside the shoe in a search result — from the published, scored
     * reviews the page itself prints, and never from anything else.
     */
    public function test_a_product_with_reviews_carries_its_rating_and_one_without_carries_none(): void
    {
        $product = Product::where('slug', 'new-balance-530')->firstOrFail();

        $this->assertArrayNotHasKey('aggregateRating', $this->block($this->page('/products/new-balance-530'), 'Product'));

        $buyer = fn (string $phone, string $name) => Customer::create(['name' => $name, 'phone' => $phone, 'password' => 'password-1234']);

        foreach ([[5, 'published', 'مریم'], [4, 'published', 'سارا'], [1, 'pending', 'نگار']] as $i => [$score, $status, $name]) {
            ProductComment::create([
                'product_id' => $product->id,
                'customer_id' => $buyer('0912000000'.$i, $name)->id,
                'body' => 'نظر '.$name,
                'rating' => $score,
                'status' => $status,
                'approved_at' => $status === 'published' ? now() : null,
            ]);
        }

        $data = $this->block($this->page('/products/new-balance-530'), 'Product');

        $this->assertSame(4.5, (float) $data['aggregateRating']['ratingValue']);
        $this->assertSame(2, $data['aggregateRating']['reviewCount'], 'a review waiting for approval was counted');
        $this->assertCount(2, $data['review']);
        $this->assertContains('مریم', array_column(array_column($data['review'], 'author'), 'name'));
    }
}
