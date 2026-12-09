<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\BranchInventory;
use App\Models\BranchOffer;
use App\Models\Category;
use App\Models\Product;
use App\Support\Catalogue\Collections;
use App\Support\Seo\Canonical;
use App\Support\Seo\Guide;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\BranchSeeder;
use Database\Seeders\CatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Pages for the searches people type (`Collections`): «کتونی سفید زنانه» at
 * `/collections/white-sneakers`, a listing narrowed to one section and to the
 * names carrying the page's words, with its own title, canonical, guide and
 * FAQ data; linked from its section and the whole listing; in the sitemap
 * while it has something in it.
 */
class CollectionPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([BranchSeeder::class, CatalogueSeeder::class]);
        app(TenantContext::class)->set(Branch::central());
        Cache::flush();
    }

    private function aShoe(string $title, string $slug, string $section = 'sneaker'): Product
    {
        $product = Product::create([
            'slug' => $slug,
            'title' => $title,
            'short_title' => mb_substr($title, 0, 20),
            'status' => 'active',
            'published_at' => now()->subMinute(),
        ]);

        $product->categories()->sync([Category::where('slug', $section)->value('id')]);

        $variant = $product->variants()->create([
            'sku' => 'VP-CLN-'.strtoupper(substr(md5($slug), 0, 8)),
            'size_value' => '38',
            'size_system' => 'EU',
            'display_color' => 'نامشخص',
            'color_family' => 'unspecified',
            'status' => 'active',
        ]);

        BranchOffer::create(['branch_id' => Branch::central()->id, 'variant_id' => $variant->id, 'price' => 3_000_000, 'status' => 'active']);
        BranchInventory::create(['branch_id' => Branch::central()->id, 'variant_id' => $variant->id, 'stock_on_hand' => 2, 'stock_reserved' => 0]);

        return $product;
    }

    private function page(string $uri): string
    {
        $this->app->forgetInstance(TenantContext::class);

        return $this->get($uri)->assertOk()->getContent();
    }

    public function test_a_collection_lists_the_names_carrying_its_words_in_its_own_section(): void
    {
        $this->aShoe('کتونی زنانه ایرفورس سفید', 'airforce-white');
        $this->aShoe('کتونی نایک وومرو', 'کتونی-نایک-وومرو-Nike-Vomero-5-رنگ-سفید');
        $this->aShoe('کتونی زنانه ایرفورس مشکی مات', 'airforce-black');
        $this->aShoe('صندل حبابی سفید', 'sandal-white', 'sandal');

        $html = $this->page('/collections/white-sneakers');

        $this->assertStringContainsString('/products/airforce-white', $html);
        $this->assertStringContainsString(rawurlencode('کتونی-نایک-وومرو-Nike-Vomero-5-رنگ-سفید'), $html, 'the colour that is only in the slug');
        $this->assertStringNotContainsString('/products/airforce-black', $html);
        $this->assertStringNotContainsString('/products/sandal-white', $html, 'another section');

        $this->assertStringContainsString('<title>خرید کتونی سفید زنانه | ویکی پلاس</title>', $html);
        $this->assertStringContainsString('<link rel="canonical" href="'.Canonical::url(url('/collections/white-sneakers')).'">', $html);
        $this->assertStringContainsString('کتونی سفید را چطور تمیز نگه دارم؟', $html);
        $this->assertStringContainsString('"@type":"FAQPage"', $html);
        $this->assertStringNotContainsString('noindex', $html);
    }

    public function test_the_section_and_the_whole_listing_link_to_the_collections_that_have_something(): void
    {
        $this->aShoe('کتونی زنانه ایرفورس سفید', 'airforce-white');
        $this->aShoe('اسلیپر حصیری مشکی', 'slipper-black', 'sandal');

        $sneakers = $this->page('/categories/sneaker');
        $this->assertStringContainsString('/collections/white-sneakers', $sneakers);
        $this->assertStringNotContainsString('/collections/slippers', $sneakers, 'a sandal search under the trainers');
        $this->assertStringNotContainsString('/collections/ankle-boots', $sneakers, 'an empty collection is not offered');

        $all = $this->page('/products');
        $this->assertStringContainsString('/collections/white-sneakers', $all);
        $this->assertStringContainsString('/collections/slippers', $all);

        $this->assertStringNotContainsString('/collections/', $this->page('/categories/sneaker?page=2'));
        $this->assertStringNotContainsString('/collections/', $this->page('/brands/nike'));

        $sitemap = $this->page('/sitemap.xml');
        $this->assertStringContainsString('/collections/white-sneakers</loc>', $sitemap);
        $this->assertStringNotContainsString('/collections/ankle-boots</loc>', $sitemap);
    }

    public function test_an_empty_collection_is_a_page_but_not_indexed_and_an_unknown_one_is_a_404(): void
    {
        $this->assertStringContainsString('noindex', $this->page('/collections/ankle-boots'));

        $this->app->forgetInstance(TenantContext::class);
        $this->get('/collections/nothing-like-this')->assertNotFound();
    }

    /**
     * «بوت چروک» was searched sixteen times in the 28 days to 2026-12-07 and
     * the shop ranked 75th for it. The four boots carry «چروک» in their live
     * titles; the row whose *slug* is `bot-pashnh-chrok` is titled «بوت چادری»
     * and must not be swept in by a Latin slug the words cannot match.
     */
    public function test_the_wrinkled_heel_boots_and_the_samba_sandals_have_pages_of_their_own(): void
    {
        $this->aShoe('بوت پاشنه چروک رنگ مشکی براق', 'bot-pashnh-chrok-4', 'boot');
        $this->aShoe('بوت چادری رنگ مشکی', 'bot-pashnh-chrok', 'boot');
        $this->aShoe('صندل ادیداس سامبا چسبی رنگ سرمه ای', 'صندل-ادیداس-سامبا-چسبی-Adidas-Samba-Sandal-رنگ-سرمه-ای', 'sandal');
        $this->aShoe('ونس آدیداس سامبا رنگ مشکی', 'samba-vans-black');

        $boots = $this->page('/collections/wrinkled-heel-boots');
        $this->assertStringContainsString('/products/bot-pashnh-chrok-4', $boots);
        $this->assertStringNotContainsString('/products/bot-pashnh-chrok"', $boots);
        $this->assertStringContainsString('<title>خرید بوت پاشنه چروک زنانه | ویکی پلاس</title>', $boots);

        $sandals = $this->page('/collections/samba-sandals');
        $this->assertStringContainsString(rawurlencode('صندل-ادیداس-سامبا-چسبی-Adidas-Samba-Sandal-رنگ-سرمه-ای'), $sandals);
        $this->assertStringNotContainsString('/products/samba-vans-black', $sandals, 'the trainer is another section');

        $this->assertStringContainsString('/collections/wrinkled-heel-boots', $this->page('/categories/boot'));
        $this->assertStringContainsString('/collections/samba-sandals', $this->page('/categories/sandal'));
    }

    /**
     * The models people search by name, written against the live titles of
     * 2026-12-09. «جردن ساق بلند … گرید A» is not «جردن وان ساق بلند» and
     * stays off that page; the Samba sandals are another section.
     */
    public function test_a_model_page_lists_that_model_and_nothing_beside_it(): void
    {
        $this->aShoe('کتونی نایک جردن وان ساق بلند رنگ مشکی قرمز', 'jordan-high-black-red');
        $this->aShoe('کتونی نایک جردن وان ساق کوتاه رنگ سفید', 'jordan-low-white');
        $this->aShoe('جردن ساق بلند سفید گرید A', 'grdn-sak-blnd-sfyd-gryd-a');
        $this->aShoe('ونس آدیداس سامبا رنگ سرمه ای', 'samba-navy');
        $this->aShoe('صندل ادیداس سامبا چسبی رنگ قهوه ای', 'samba-sandal-brown', 'sandal');
        $this->aShoe('کتونی نایک وومرو رنگ موکا', 'vomero-mocha');

        $high = $this->page('/collections/jordan-1-high');
        $this->assertStringContainsString('/products/jordan-high-black-red', $high);
        $this->assertStringNotContainsString('/products/jordan-low-white', $high);
        $this->assertStringNotContainsString('/products/grdn-sak-blnd-sfyd-gryd-a', $high);

        $low = $this->page('/collections/jordan-1-low');
        $this->assertStringContainsString('/products/jordan-low-white', $low);
        $this->assertStringNotContainsString('/products/jordan-high-black-red', $low);

        $samba = $this->page('/collections/adidas-samba');
        $this->assertStringContainsString('/products/samba-navy', $samba);
        $this->assertStringNotContainsString('/products/samba-sandal-brown', $samba);
        $this->assertStringContainsString('<title>خرید آدیداس سامبا زنانه | ویکی پلاس</title>', $samba);

        $this->assertStringContainsString('/products/vomero-mocha', $this->page('/collections/nike-vomero'));
        $this->assertStringContainsString('/collections/jordan-1-high', $this->page('/categories/sneaker'));
    }

    public function test_every_collection_names_a_real_section_and_writes_three_questions(): void
    {
        $sections = Category::pluck('slug')->all();

        foreach (Collections::ALL as $slug => $collection) {
            $this->assertContains($collection['category'], $sections, $slug);
            $this->assertLessThanOrEqual(160, mb_strlen($collection['description']), $slug);
            $this->assertCount(3, array_filter(Guide::blocks($collection['guide']), fn ($b) => $b['question'] !== null), $slug);
            $this->assertStringNotContainsString('اصل', $collection['guide'].$collection['description'], $slug);
        }
    }

    public function test_the_sport_shoes_page_gathers_the_running_models_and_leaves_the_rest(): void
    {
        $this->aShoe('کتونی نایک وی تو کی Nike V2K رنگ نقره ای', 'کتونی-نایک-وی-تو-کی-Nike-V2K-رنگ-نقره-ای');
        $this->aShoe('کتونی آن رانینگ', 'کتونی-آن-رانینگ-ON-Running-رنگ-مشکی');
        $this->aShoe('ونس آدیداس سامبا', 'ونس-آدیداس-سامبا-Adidas-Samba-رنگ-قهوه-ای');

        $html = $this->page('/collections/sport-sneakers');

        $this->assertStringContainsString(rawurlencode('کتونی-نایک-وی-تو-کی-Nike-V2K-رنگ-نقره-ای'), $html);
        $this->assertStringContainsString(rawurlencode('کتونی-آن-رانینگ-ON-Running-رنگ-مشکی'), $html);
        $this->assertStringNotContainsString(rawurlencode('ونس-آدیداس-سامبا-Adidas-Samba-رنگ-قهوه-ای'), $html);
        $this->assertStringContainsString('<title>خرید کفش ورزشی زنانه | ویکی پلاس</title>', $html);
        $this->assertStringContainsString('می‌توانم کفش ورزشی را قسطی بخرم؟', $html);
    }
}
