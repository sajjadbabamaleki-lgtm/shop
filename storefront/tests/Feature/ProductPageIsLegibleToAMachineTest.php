<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Product;
use App\Support\Seo\PageFacts;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\BranchSeeder;
use Database\Seeders\CatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * What a program is told a product page is about.
 *
 * **ترب, 2026-09-15 and again 2026-09-19:** «لینک‌های ارسالی شما همچنان فاقد
 * محصول می‌باشند و محتوای کالا در آن‌ها یافت نمی‌شود. این موارد مربوط به زیرساخت
 * سایت شماست.» Measured from a GitHub runner against a live, in-stock,
 * entirely ordinary product page the same morning:
 *
 *     title:       <title>VikyPlus</title>
 *     og:title:    (none)
 *     json-ld:     0 blocks
 *     itemprop:    0 attributes
 *     canonical:   (none)
 *     description: the same sentence as every other page on the site
 *
 * The shoe's name, its price and its stock were all on the page — as words for
 * a person, and in not one of the fields a program reads. Every check this
 * repository had rendered pages and counted pixels, which is a question about
 * what a *person* sees, so none of them could fail on this. That is what this
 * file is for, and it asserts the fields rather than the appearance.
 */
class ProductPageIsLegibleToAMachineTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([BranchSeeder::class, CatalogueSeeder::class]);
    }

    private function shoe(): Product
    {
        return Product::where('slug', 'new-balance-530')->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function structuredData(string $path): array
    {
        $html = $this->get($path)->assertOk()->getContent();

        $this->assertMatchesRegularExpression(
            '~<script type="application/ld\+json">~',
            $html,
            'The page carries no JSON-LD at all, which is the field an aggregator reads first.',
        );

        preg_match('~<script type="application/ld\+json">\s*(.*?)\s*</script>~s', $html, $m);

        $data = json_decode($m[1], true);

        $this->assertIsArray($data, 'The JSON-LD block is not valid JSON: '.json_last_error_msg());

        return $data;
    }

    /**
     * The title names the shoe. This is the whole of what ترب's first check
     * looks at, and it said «VikyPlus» on all 128 products.
     */
    public function test_the_title_names_the_shoe_and_not_the_shop(): void
    {
        $product = $this->shoe();

        $html = $this->get('/products/'.$product->slug)->assertOk()->getContent();

        preg_match('~<title>(.*?)</title>~s', $html, $m);

        $this->assertStringContainsString($product->title, $m[1] ?? '');
    }

    /**
     * And the description describes *this* shoe.
     *
     * Asserted as «not the site-wide sentence» as well as «contains the
     * name», because the failure being fixed was not a missing tag — it was a
     * tag that was there, was valid, and said the same thing on every page.
     */
    public function test_the_description_describes_this_shoe(): void
    {
        $product = $this->shoe();

        $html = $this->get('/products/'.$product->slug)->assertOk()->getContent();

        preg_match('~<meta name="description" content="([^"]*)">~u', $html, $m);

        $this->assertNotEmpty($m[1] ?? '', 'The product page has no description at all.');
        $this->assertStringContainsString($product->title, $m[1]);
        $this->assertStringNotContainsString(
            'فروشگاه اینترنتی کیف و کفش زنانه: کتانی',
            $m[1],
            'The product page is still serving the site-wide description, so every product looks alike to a crawler.',
        );
    }

    /** One page, one address it wants to be known by. */
    public function test_the_page_says_which_address_it_is(): void
    {
        $product = $this->shoe();

        $this->get('/products/'.$product->slug)
            ->assertOk()
            ->assertSee('<link rel="canonical" href="'.url('/products/'.$product->slug).'">', false);
    }

    /**
     * The block an aggregator actually reads, and every field in it.
     *
     * Not «a JSON-LD block exists»: a block with the shop's name in it would
     * pass that and would be the same failure in a new syntax.
     */
    public function test_the_structured_data_is_the_shoe_its_price_and_its_shelf(): void
    {
        $product = $this->shoe();
        $data = $this->structuredData('/products/'.$product->slug);

        $this->assertSame('Product', $data['@type']);
        $this->assertSame(PageFacts::nameWithColour($product->load('variants')), $data['name']);
        $this->assertSame(url('/products/'.$product->slug), $data['url']);
        $this->assertNotEmpty($data['image'], 'A product with no image in its structured data is half a listing.');
        $this->assertSame($product->brand?->name, $data['brand']['name'] ?? null);

        $offers = $data['offers'] ?? [];

        // Every size of the seeded shoe is one price, so it is a single
        // Offer — the only shape Google's merchant listing reads.
        $this->assertSame('Offer', $offers['@type'] ?? null);
        $this->assertSame('https://schema.org/NewCondition', $offers['itemCondition'] ?? null);
        $this->assertSame('IRR', $offers['priceCurrency'] ?? null);
        $this->assertIsInt($offers['price'] ?? null);
        $this->assertGreaterThan(0, $offers['price']);
        $this->assertSame('https://schema.org/InStock', $offers['availability'] ?? null);
    }

    /**
     * Search Console, 2026-12-11: «Invalid value in field 'category'» — the
     * field carried the section's Persian name. It is Google's taxonomy now,
     * and a section with no mapping sends none.
     */
    public function test_the_category_is_a_google_taxonomy_path(): void
    {
        $shoe = $this->shoe();
        $data = $this->structuredData('/products/'.$shoe->slug);

        $this->assertSame('Apparel & Accessories > Shoes', $data['category'] ?? null);

        $shoe->categories()->update(['slug' => 'something-new']);
        $this->assertArrayNotHasKey('category', $this->structuredData('/products/'.$shoe->slug));
    }

    /**
     * Delivery and the exchange rule, said to Google exactly as `/terms`
     * says them to a shopper — both read `storefront.content`. No shipping
     * rate: a پس‌کرایه parcel's tariff is the carrier's, and nought would
     * read as free delivery.
     */
    public function test_the_offer_says_how_it_ships_and_how_it_is_exchanged(): void
    {
        config(['storefront.content.exchange_days' => 3, 'storefront.content.dispatch_days' => 3,
            'storefront.content.delivery_days_min' => 3, 'storefront.content.delivery_days_max' => 5]);

        $offers = $this->structuredData('/products/'.$this->shoe()->slug)['offers'];

        $ship = $offers['shippingDetails'];
        $this->assertSame('IR', $ship['shippingDestination']['addressCountry']);
        $this->assertSame(3, $ship['deliveryTime']['handlingTime']['maxValue']);
        $this->assertSame([3, 5], [$ship['deliveryTime']['transitTime']['minValue'], $ship['deliveryTime']['transitTime']['maxValue']]);
        $this->assertArrayNotHasKey('shippingRate', $ship);

        $policy = $offers['hasMerchantReturnPolicy'];
        $this->assertSame(3, $policy['merchantReturnDays']);
        $this->assertSame('https://schema.org/ExchangeRefund', $policy['refundType']);
        $this->assertSame('https://schema.org/ReturnFeesCustomerResponsibility', $policy['returnFees']);
        $this->assertStringEndsWith('/terms', $policy['merchantReturnLink']);

        $this->get('/terms')->assertOk()->assertSee('۳');
    }

    /**
     * **The price is Rial and says `IRR`, and the feed's is Toman.**
     *
     * The two are the same money answering two schemas, and the way to be
     * wrong here is silent and costs a factor of ten in public — so it is
     * pinned against what the offer actually holds.
     */
    public function test_the_price_is_the_rial_the_shop_stores(): void
    {
        $product = $this->shoe();

        $price = app(TenantContext::class)->forBranch(
            Branch::central(),
            fn () => Product::where('slug', $product->slug)->firstOrFail()->offerHere()->price,
        );

        $data = $this->structuredData('/products/'.$product->slug);

        $this->assertSame($price, $data['offers']['price']);
    }

    /** Sizes priced differently keep the range: one price would be false. */
    public function test_sizes_priced_differently_keep_the_range(): void
    {
        // Two sizes; the New Balance has one.
        $product = Product::where('slug', 'nike-v2k-run')->firstOrFail();

        app(TenantContext::class)->forBranch(Branch::central(), function () use ($product) {
            $offer = $product->variants()->orderBy('id')->firstOrFail()->offer;
            $offer->forceFill(['price' => $offer->price + 1_000_000, 'compare_at_price' => null])->save();
        });

        $offers = $this->structuredData('/products/'.$product->slug)['offers'];

        $this->assertSame('AggregateOffer', $offers['@type']);
        $this->assertLessThan($offers['highPrice'], $offers['lowPrice']);
        $this->assertArrayNotHasKey('price', $offers);
    }

    /** A shoe with nothing on the shelf says so rather than saying nothing. */
    public function test_an_empty_shelf_is_reported_as_out_of_stock(): void
    {
        $product = $this->shoe();

        app(TenantContext::class)->forBranch(Branch::central(), function () use ($product) {
            foreach ($product->variants as $variant) {
                $variant->stock?->forceFill(['stock_on_hand' => 0, 'stock_reserved' => 0])->save();
            }
        });

        $data = $this->structuredData('/products/'.$product->slug);

        $this->assertSame('https://schema.org/OutOfStock', $data['offers']['availability']);
    }

    /**
     * A retired shoe says «Discontinued» in the field, not only in Persian.
     *
     * ترب read «این محصول دیگر عرضه نمی‌شود» and answered «فاقد محصول». This is
     * the same sentence in the vocabulary their side of the conversation uses.
     */
    public function test_a_retired_shoe_is_marked_discontinued(): void
    {
        $product = Product::where('slug', 'on-cloudtilt')->firstOrFail();
        $product->forceFill(['status' => 'archived', 'published_at' => null])->save();

        $data = $this->structuredData('/products/on-cloudtilt');

        $this->assertSame('Product', $data['@type']);
        $this->assertSame(PageFacts::nameWithColour($product->load('variants')), $data['name']);
        $this->assertSame('https://schema.org/Discontinued', $data['offers']['availability']);
    }

    /**
     * Every other page names itself too.
     *
     * Until December only a product page did: the home page, the listing and
     * every category were «VikyPlus» in a search result. The home page keeps
     * the shop's name first and says what the shop sells; the listing says
     * what it lists.
     */
    public function test_the_home_page_and_the_listing_name_themselves(): void
    {
        $home = $this->get('/')->assertOk()->getContent();
        preg_match('~<title>(.*?)</title>~s', $home, $m);
        $this->assertSame(config('storefront.seo.home_title'), html_entity_decode($m[1] ?? ''));

        $listing = $this->get('/products')->assertOk()->getContent();
        preg_match('~<title>(.*?)</title>~s', $listing, $m);
        $this->assertStringContainsString('ویکی پلاس', html_entity_decode($m[1] ?? ''));
        $this->assertNotSame('VikyPlus', $m[1] ?? '');
    }
}
