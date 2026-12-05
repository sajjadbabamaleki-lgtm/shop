<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Support\Seo\Guide;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\BranchSeeder;
use Database\Seeders\CatalogueSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * «سئو برندها و دسته‌ها»: the screen that writes what a brand page and a
 * section page tell a search engine — and that the storefront then reads it.
 * The shop had been told to fill in these fields before any screen could.
 */
class SeoPanelTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RolesAndPermissionsSeeder::class, BranchSeeder::class, CatalogueSeeder::class]);

        app(TenantContext::class)->set(Branch::central());

        $this->staff = User::factory()->create();
        $this->staff->roles()->attach(Role::where('slug', Role::ADMIN)->firstOrFail());
        $this->staff = $this->staff->fresh();
    }

    public function test_the_screen_lists_every_brand_and_section(): void
    {
        $response = $this->actingAs($this->staff, 'web')->get('/admin/seo')->assertOk();

        foreach (Brand::where('is_active', true)->pluck('name') as $name) {
            $response->assertSee($name);
        }

        foreach (Category::where('is_active', true)->pluck('name') as $name) {
            $response->assertSee($name);
        }
    }

    public function test_a_brand_description_reaches_its_page(): void
    {
        $brand = Brand::where('slug', 'nike')->firstOrFail();

        $this->actingAs($this->staff, 'web')
            ->post('/admin/seo/brands/'.$brand->slug, ['description' => '  کفش نایک اصل،   با ارسال سریع.  '])
            ->assertRedirect('/admin/seo');

        $this->assertSame('کفش نایک اصل، با ارسال سریع.', $brand->fresh()->description);

        app(TenantContext::class)->forget();
        $this->get('/brands/nike')->assertSee('<meta name="description" content="کفش نایک اصل، با ارسال سریع.">', false);
    }

    public function test_a_section_title_and_description_reach_its_page_and_emptying_them_restores_the_automatic_ones(): void
    {
        $category = Category::where('is_active', true)->orderBy('position')->firstOrFail();

        $this->actingAs($this->staff, 'web')
            ->post('/admin/seo/categories/'.$category->slug, ['seo_title' => 'خرید کتونی زنانه', 'seo_description' => 'جمله‌ای برای گوگل.'])
            ->assertRedirect('/admin/seo');

        app(TenantContext::class)->forget();
        $this->get('/categories/'.$category->slug)
            ->assertSee('<title>خرید کتونی زنانه | ویکی پلاس</title>', false)
            ->assertSee('<meta name="description" content="جمله‌ای برای گوگل.">', false);

        app(TenantContext::class)->set(Branch::central());
        $this->actingAs($this->staff, 'web')
            ->post('/admin/seo/categories/'.$category->slug, ['seo_title' => '', 'seo_description' => ''])
            ->assertRedirect('/admin/seo');

        $this->assertNull($category->fresh()->seo_title);
        $this->assertNull($category->fresh()->seo_description);
    }

    public function test_a_brand_guide_is_written_in_the_panel_and_read_on_its_page_and_by_google(): void
    {
        $guide = "کتونی نایک برای پیاده‌روی روزانه ساخته شده.\r\n\r\n\r\nسایز نایک را چطور انتخاب کنم؟\r\nیک سایز بزرگ‌تر از کفش همیشگی.  \r\n\r\nبند <b>آخر</b>";

        $this->actingAs($this->staff, 'web')
            ->post('/admin/seo/brands/nike', ['description' => 'یک جمله.', 'seo_body' => $guide])
            ->assertRedirect('/admin/seo');

        $this->assertSame(
            "کتونی نایک برای پیاده‌روی روزانه ساخته شده.\n\nسایز نایک را چطور انتخاب کنم؟\nیک سایز بزرگ‌تر از کفش همیشگی.\n\nبند <b>آخر</b>",
            Brand::where('slug', 'nike')->value('seo_body'),
            'the blank lines are the format, so they are kept; only the extra ones go',
        );

        $this->app->forgetInstance(TenantContext::class);
        auth()->logout();

        $page = $this->get('/brands/nike')->assertOk();
        $page->assertSee('<p class="vp-shop-about-text">کتونی نایک برای پیاده‌روی روزانه ساخته شده.</p>', false);
        $page->assertSee('<h3 class="vp-shop-about-title">سایز نایک را چطور انتخاب کنم؟</h3>', false);
        $page->assertSee('<p class="vp-shop-about-text">یک سایز بزرگ‌تر از کفش همیشگی.</p>', false);
        $page->assertDontSee('<b>آخر</b>', false);
        $page->assertSee('&lt;b&gt;آخر&lt;/b&gt;', false);

        preg_match_all('~<script type="application/ld\+json">(.*?)</script>~s', $page->getContent(), $blocks);
        $faq = collect($blocks[1])->map(fn ($json) => json_decode($json, true))->firstWhere('@type', 'FAQPage');

        $this->assertNotNull($faq, 'the questions are FAQPage data as well as text');
        $this->assertSame('سایز نایک را چطور انتخاب کنم؟', $faq['mainEntity'][0]['name']);
        $this->assertSame('یک سایز بزرگ‌تر از کفش همیشگی.', $faq['mainEntity'][0]['acceptedAnswer']['text']);
        $this->assertCount(1, $faq['mainEntity'], 'a paragraph is not a question');

        $this->get('/search?q=nike')->assertDontSee('vp-shop-about', false);
    }

    public function test_a_section_guide_reaches_its_page_without_a_sentence_above_it(): void
    {
        $category = Category::where('is_active', true)->firstOrFail();
        $category->forceFill(['seo_description' => null, 'description' => null])->save();

        $this->actingAs($this->staff, 'web')
            ->post('/admin/seo/categories/'.$category->slug, ['seo_title' => '', 'seo_description' => '', 'seo_body' => 'فقط راهنما.'])
            ->assertRedirect('/admin/seo');

        $this->app->forgetInstance(TenantContext::class);
        auth()->logout();

        $this->get('/categories/'.$category->slug)
            ->assertOk()
            ->assertSee('<p class="vp-shop-about-text">فقط راهنما.</p>', false)
            ->assertDontSee('<p class="vp-shop-about-text"></p>', false);
    }

    public function test_a_shopper_and_a_stranger_cannot_reach_it(): void
    {
        $this->assertContains($this->get('/admin/seo')->status(), [302, 403]);

        $brand = Brand::where('slug', 'nike')->firstOrFail();
        $status = $this->post('/admin/seo/brands/'.$brand->slug, ['description' => 'x'])->status();
        $this->assertTrue(in_array($status, [302, 403], true), "a stranger's post answered {$status}");
        $this->assertNotSame('x', $brand->fresh()->description);
    }

    /**
     * The written copy fills a blank and never a sentence the shop typed.
     */
    public function test_the_shipped_guides_fill_only_blanks_and_each_asks_three_questions(): void
    {
        Brand::where('slug', 'jordan')->update(['seo_body' => 'راهنمای خود فروشگاه']);

        $migration = require database_path('migrations/2026_12_05_100000_write_a_buying_guide_for_every_brand_and_section.php');
        $migration->up();

        $this->assertSame('راهنمای خود فروشگاه', Brand::where('slug', 'jordan')->value('seo_body'));

        $guides = Brand::whereNotNull('seo_body')->where('slug', '!=', 'jordan')->pluck('seo_body')
            ->merge(Category::whereNotNull('seo_body')->pluck('seo_body'));

        $this->assertNotEmpty(Brand::where('slug', 'nike')->value('seo_body'));
        $this->assertNotEmpty(Category::where('slug', 'sneaker')->value('seo_body'));

        foreach ($guides as $guide) {
            $blocks = Guide::blocks($guide);
            $this->assertCount(3, array_filter($blocks, fn ($b) => $b['question'] !== null), $guide);
            $this->assertCount(2, array_filter($blocks, fn ($b) => $b['question'] === null), $guide);
            $this->assertStringNotContainsString('اصل', $guide, 'the shoes are not, and the copy never says so');
        }

        $this->app->forgetInstance(TenantContext::class);
        $this->get('/brands/nike')->assertOk()->assertSee('سایز کتونی نایک را چطور انتخاب کنم؟');
    }

    public function test_the_shipped_copy_fills_only_blanks(): void
    {
        Brand::where('slug', 'nike')->update(['description' => null]);
        Brand::where('slug', 'jordan')->update(['description' => 'نوشتهٔ خود فروشگاه']);

        $migration = require database_path('migrations/2026_12_01_120000_write_the_seo_copy_for_brands_and_sections.php');
        $migration->up();

        $this->assertStringStartsWith('خرید کتونی نایک', (string) Brand::where('slug', 'nike')->value('description'));
        $this->assertSame('نوشتهٔ خود فروشگاه', Brand::where('slug', 'jordan')->value('description'));

        foreach (Brand::whereNotNull('description')->pluck('description') as $sentence) {
            $this->assertLessThanOrEqual(160, mb_strlen($sentence), 'a description longer than a search result is cut mid-word');
        }
    }

    /**
     * The seven test items go, matched on slug *and* title; a real product
     * that happens to carry one of those slugs stays.
     */
    public function test_the_test_items_are_deleted_and_nothing_else(): void
    {
        $shoe = Product::where('slug', 'new-balance-530')->firstOrFail();
        $fake = $shoe->replicate()->forceFill(['slug' => 'tsty', 'title' => 'تستی']);
        $fake->save();
        $real = $shoe->replicate()->forceFill(['slug' => 'mhsol', 'title' => 'کتونی واقعی']);
        $real->save();

        $migration = require database_path('migrations/2026_12_01_130000_delete_the_test_items_from_the_shop.php');
        $migration->up();

        $this->assertDatabaseMissing('products', ['id' => $fake->id]);
        $this->assertDatabaseHas('products', ['id' => $real->id]);
        $this->assertDatabaseHas('products', ['id' => $shoe->id]);
    }
}
