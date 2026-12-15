<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Brand;
use App\Models\DigikalaBrandMap;
use App\Models\DigikalaCategoryMap;
use App\Models\DigikalaListing;
use App\Models\DigikalaSetting;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Support\Digikala\FollowUp;
use App\Support\Digikala\Price;
use App\Support\Digikala\SendProduct;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\BranchSeeder;
use Database\Seeders\CatalogueSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * «دیجی‌کالا»: the shop's shoes to its Digikala seller account, priced by
 * their own markup, and kept in step. Digikala is faked with the response
 * shapes of their specification and their sandbox.
 */
class DigikalaTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;

    private Product $shoe;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RolesAndPermissionsSeeder::class, BranchSeeder::class, CatalogueSeeder::class]);
        app(TenantContext::class)->set(Branch::central());

        $this->staff = User::factory()->create();
        $this->staff->roles()->attach(Role::where('slug', Role::ADMIN)->firstOrFail());
        $this->staff = $this->staff->fresh();

        $this->shoe = Product::query()->whereHas('media')->whereHas('categories')->with(['categories', 'media', 'variants'])->firstOrFail();

        config(['services.digikala.token' => 'test-token']);
        Http::preventStrayRequests();
    }

    private function mapSection(): DigikalaCategoryMap
    {
        return DigikalaCategoryMap::query()->create([
            'category_id' => $this->shoe->categories->first()->id,
            'dk_category_id' => 7001,
            'dk_category_title' => 'کفش ورزشی زنانه',
            'attributes' => ['11' => 501, '12' => 'جیر'],
            'product_type_id' => 302,
            'origin' => 'iranian',
        ]);
    }

    /** Two attributes nothing in a shoe's own words can answer, so the section's answer is what goes. */
    private function definitions(): PromiseInterface
    {
        return Http::response(['status' => 'ok', 'data' => ['category_group_attributes' => [
            ['attributes' => [
                '11' => ['id' => 11, 'title' => 'گروه سنی', 'type' => 'select', 'required' => true, 'values' => ['501' => ['text' => 'بزرگسال']]],
                '12' => ['id' => 12, 'title' => 'جزئیات', 'type' => 'text', 'required' => false, 'values' => []],
            ]],
        ]]]);
    }

    public function test_the_digikala_price_is_the_site_price_plus_the_markup_rounded_up(): void
    {
        $settings = DigikalaSetting::current();
        $settings->forceFill(['markup_percent' => 28])->save();

        // 2,000,000 Toman × 1.28 = 2,560,000 Toman, already round.
        $this->assertSame(25_600_000, Price::for(20_000_000, null, $settings));
        // 1,234,000 × 1.28 = 1,579,520 → up to 1,580,000.
        $this->assertSame(15_800_000, Price::for(12_340_000, null, $settings));

        $override = new DigikalaListing(['price_override' => 19_990_000]);
        $this->assertSame(19_990_000, Price::for(20_000_000, $override, $settings));
    }

    public function test_the_screen_opens_without_a_token_and_says_where_it_goes(): void
    {
        config(['services.digikala.token' => null]);

        $this->actingAs($this->staff, 'web')->get('/admin/digikala')
            ->assertOk()
            ->assertSee('وصل کردن به دیجی‌کالا')
            ->assertSee('ساخت کلید')
            ->assertSee($this->shoe->title);
    }

    public function test_a_shoe_whose_section_is_not_matched_cannot_be_sent(): void
    {
        $this->assertNotNull(SendProduct::blocker($this->shoe));

        $this->mapSection();
        $this->assertNull(SendProduct::blocker($this->shoe->fresh(['categories', 'media'])));
    }

    public function test_a_brand_not_sold_as_original_goes_as_miscellaneous_resembling_it(): void
    {
        $brand = Brand::query()->firstOrFail();
        $this->shoe->forceFill(['brand_id' => $brand->id])->save();

        $this->assertSame(['brand_id' => 719, 'fake' => true], SendProduct::brand($this->shoe));

        DigikalaBrandMap::query()->create(['brand_id' => $brand->id, 'dk_brand_id' => 88, 'original' => false]);
        $this->assertSame(['brand_id' => 719, 'fake' => true, 'reference_brand_id' => 88], SendProduct::brand($this->shoe));

        DigikalaBrandMap::query()->where('brand_id', $brand->id)->update(['original' => true]);
        $this->assertSame(['brand_id' => 88, 'fake' => false], SendProduct::brand($this->shoe));
    }

    private function kinds(): PromiseInterface
    {
        return Http::response(['status' => 'ok', 'data' => ['isValid' => true, 'bind' => [
            'category_product_types' => [['value' => '301', 'text' => 'کتانی'], ['value' => '302', 'text' => 'اسنیکر']],
            'divisions' => [['value' => '41', 'text' => 'کفش زنانه']],
        ]]]);
    }

    public function test_a_category_with_kinds_wants_one_chosen_before_anything_is_sent(): void
    {
        $this->mapSection()->update(['product_type_id' => null]);
        Http::fake([
            '*/product-creation/attributes/*' => $this->definitions(),
            '*/product-creation/category/*/validation' => $this->kinds(),
        ]);

        $this->actingAs($this->staff, 'web')->post('/admin/digikala/send', ['products' => [$this->shoe->id]]);

        $this->assertStringContainsString('نوع کالا', (string) DigikalaListing::query()->where('product_id', $this->shoe->id)->value('note'));
        Http::assertNotSent(fn (Request $r) => str_ends_with($r->url(), '/product/detail/validation'));
    }

    public function test_sending_walks_their_creation_flow_and_waits_for_approval(): void
    {
        $this->mapSection();
        DigikalaCategoryMap::query()->update(['product_type_id' => 302]);

        Http::fake([
            '*/product-creation/attributes/*' => $this->definitions(),
            '*/product-creation/category/*/validation' => $this->kinds(),
            '*/product-creation/product/detail/validation' => Http::response(['status' => 'ok', 'data' => ['is_valid' => true, 'errors' => [], 'draft_product_id' => 555]]),
            '*/product-creation/images/upload' => Http::response(['status' => 'ok', 'data' => ['data' => ['id' => 'img-1']]]),
            '*/product-creation/images/ai' => Http::response(['status' => 'ok', 'data' => ['isValid' => true, 'data' => []]]),
            '*/product-creation/attributes' => Http::response(['status' => 'ok', 'data' => []]),
            '*/product-creation/555/auto-title' => Http::response(['status' => 'ok', 'data' => ['title_fa' => 'کفش', 'enable_edit' => true]]),
            '*/product-creation/auto-title/save' => Http::response(['status' => 'ok', 'data' => []]),
            '*/product-creation/save' => Http::response(['status' => 'ok', 'data' => ['data' => ['product_id' => 9900]]]),
        ]);

        $this->actingAs($this->staff, 'web')
            ->post('/admin/digikala/send', ['products' => [$this->shoe->id]])
            ->assertSessionHasNoErrors();

        $listing = DigikalaListing::query()->where('product_id', $this->shoe->id)->firstOrFail();
        $this->assertSame('submitted', $listing->status);
        $this->assertSame(9900, (int) $listing->dk_product_id);

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/product/detail/validation')
            && $r['category_id'] === 7001 && $r['brand_id'] === 719 && $r->hasHeader('Authorization', 'Bearer test-token')
            && $r['product_type_ids'] === [302] && $r['division_id'] === 41
            && $r['general_mefa_id'] === 8162 && $r['is_iranian'] === true);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/product-creation/attributes')
            && $r['draft_product_id'] === 555 && $r['attributes'] === ['11' => 501, '12' => 'جیر']);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/product-creation/save')
            && $r['photos_detail']['main_image'] === 'img-1');
    }

    public function test_a_category_listing_its_divisions_by_title_is_sent_as_its_own_division(): void
    {
        $this->mapSection();
        DigikalaCategoryMap::query()->update(['product_type_id' => 302]);

        Http::fake([
            '*/product-creation/attributes/*' => $this->definitions(),
            '*/product-creation/category/*/validation' => Http::response(['status' => 'ok', 'data' => ['bind' => [
                'category_product_types' => [['value' => '302', 'text' => 'بندی']],
                'divisions' => ['کفش روزمره'],
            ]]]),
            '*/product-creation/product/detail/validation' => Http::response(['status' => 'error', 'errors' => ['division_id' => ['Value "<NULL>" is empty']]], 400),
        ]);

        $this->actingAs($this->staff, 'web')->post('/admin/digikala/send', ['products' => [$this->shoe->id]]);

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/product/detail/validation') && $r['division_id'] === 7001);
        // Refused all the same, the note carries what Digikala listed.
        $this->assertStringContainsString('کفش روزمره', (string) DigikalaListing::query()->where('product_id', $this->shoe->id)->value('note'));
    }

    public function test_an_imported_section_sends_the_imported_general_id(): void
    {
        $this->assertSame('8163', (new DigikalaCategoryMap(['origin' => 'imported']))->generalId());
        $this->assertSame('123', (new DigikalaCategoryMap(['origin' => 'imported', 'general_mefa_id' => ' 123 ']))->generalId());
        $this->assertSame('8162', (new DigikalaCategoryMap)->generalId());
    }

    public function test_an_attribute_shape_they_refuse_is_followed_by_the_next(): void
    {
        $this->mapSection();
        $shapes = [];

        Http::fake(function (Request $r) use (&$shapes) {
            $url = $r->url();

            return match (true) {
                str_contains($url, '/product-creation/attributes/') => $this->definitions(),
                str_contains($url, '/category/') => $this->kinds(),
                str_ends_with($url, '/product/detail/validation') => Http::response(['status' => 'ok', 'data' => ['is_valid' => true, 'draft_product_id' => 555]]),
                str_ends_with($url, '/images/upload') => Http::response(['status' => 'ok', 'data' => ['data' => ['id' => 'img-1']]]),
                str_ends_with($url, '/images/ai') => Http::response(['status' => 'ok', 'data' => ['isValid' => true, 'data' => []]]),
                str_ends_with($url, '/product-creation/attributes') => ($shapes[] = $r['attributes']) && array_is_list($r['attributes']) && isset($r['attributes'][0]['id'])
                    ? Http::response(['status' => 'ok', 'data' => []])
                    : Http::response(['status' => 'error', 'errors' => ['attributes' => ['کلید در آرایه وجود ندارد']]], 400),
                str_contains($url, '/auto-title') => Http::response(['status' => 'ok', 'data' => ['title_fa' => 'کفش', 'enable_edit' => true]]),
                default => Http::response(['status' => 'ok', 'data' => ['data' => ['product_id' => 9900]]]),
            };
        });

        $this->actingAs($this->staff, 'web')->post('/admin/digikala/send', ['products' => [$this->shoe->id]]);

        $this->assertCount(2, $shapes);
        $this->assertSame('submitted', DigikalaListing::query()->where('product_id', $this->shoe->id)->value('status'));
    }

    public function test_a_main_photograph_their_check_refuses_stops_the_send_with_its_reasons(): void
    {
        $this->mapSection();

        Http::fake([
            '*/product-creation/attributes/*' => $this->definitions(),
            '*/product-creation/category/*/validation' => $this->kinds(),
            '*/product-creation/product/detail/validation' => Http::response(['status' => 'ok', 'data' => ['is_valid' => true, 'draft_product_id' => 555]]),
            '*/product-creation/images/upload' => Http::response(['status' => 'ok', 'data' => ['data' => ['id' => 'img-1']]]),
            '*/product-creation/images/ai' => Http::response(['status' => 'ok', 'data' => ['isValid' => false, 'data' => ['بک گراند عکس بهتر است سفید باشد']]]),
        ]);

        $this->actingAs($this->staff, 'web')->post('/admin/digikala/send', ['products' => [$this->shoe->id]]);

        $listing = DigikalaListing::query()->where('product_id', $this->shoe->id)->firstOrFail();
        $this->assertSame('failed', $listing->status);
        $this->assertStringContainsString('بک گراند عکس بهتر است سفید باشد', (string) $listing->note);
        Http::assertNotSent(fn (Request $r) => str_ends_with($r->url(), '/product-creation/save'));
    }

    public function test_a_refusal_is_kept_in_their_words(): void
    {
        $this->mapSection();

        Http::fake([
            '*/product-creation/attributes/*' => $this->definitions(),
            '*/product-creation/category/*/validation' => $this->kinds(),
            '*/product-creation/product/detail/validation' => Http::response(['status' => 'error', 'errors' => ['model' => ['مدل نامعتبر است']]], 400),
        ]);

        $this->actingAs($this->staff, 'web')->post('/admin/digikala/send', ['products' => [$this->shoe->id]]);

        $listing = DigikalaListing::query()->where('product_id', $this->shoe->id)->firstOrFail();
        $this->assertSame('failed', $listing->status);
        $this->assertStringContainsString('مدل نامعتبر است', (string) $listing->note);
    }

    public function test_after_approval_every_size_is_created_at_the_digikala_price_then_only_changes_are_sent(): void
    {
        $this->mapSection();
        $listing = DigikalaListing::query()->create(['product_id' => $this->shoe->id, 'status' => 'submitted', 'dk_product_id' => 9900]);

        $sizes = $this->shoe->variants->pluck('size_value')->map(fn ($s, $i) => ['id' => 300 + $i, 'titleFa' => (string) $s, 'titleEn' => (string) $s])->values()->all();
        $variantId = 1000;

        Http::fake([
            '*/variants/creation/themes/*' => Http::response(['status' => 'ok', 'data' => ['items' => $sizes, 'pager' => ['total_pages' => 1]]]),
            '*/variants/creation/9900' => function (Request $r) use (&$variantId) {
                return $r->method() === 'GET'
                    ? Http::response(['status' => 'ok', 'data' => ['global_error_message' => '', 'warranty_options' => [['id' => 42, 'title' => 'اصالت']], 'themes' => [['id' => 7, 'label' => 'سایز', 'themeType' => 'sized']]]])
                    : Http::response(['status' => 'ok', 'data' => ['id' => $variantId++]]);
            },
            '*/batch/variant/update' => Http::response(['status' => 'ok', 'data' => []]),
            '*/batch/variant/seller-stock/update' => Http::response(['status' => 'ok', 'data' => []]),
        ]);

        $done = app(FollowUp::class)->run();

        $this->assertSame(1, $done['approved']);
        $this->assertSame('live', $listing->fresh()->status);

        $listed = app(TenantContext::class)->forBranch(Branch::central(), fn () => $this->shoe->fresh('variants')->variants->filter->isListed());
        $this->assertSame($listed->count(), $listing->sizes()->count());

        $first = $listed->first();
        $expected = Price::for((int) $first->offer->price, $listing, DigikalaSetting::current());
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/variants/creation/9900')
            && $r['price'] === $expected && $r['warranty_id'] === 42 && $r['site'] === 'digikala');

        // Nothing moved: nothing is sent.
        Http::fake();
        $this->assertSame(0, app(FollowUp::class)->sync(DigikalaSetting::current()));
        Http::assertNothingSent();

        // The markup changes: every price goes again, the stock does not.
        DigikalaSetting::current()->forceFill(['markup_percent' => 40])->save();
        app(TenantContext::class)->forBranch(Branch::central(), fn () => app(FollowUp::class)->sync(DigikalaSetting::current()));
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/batch/variant/update') && count($r['items']) === $listed->count());
        Http::assertNotSent(fn (Request $r) => str_ends_with($r->url(), '/seller-stock/update'));
    }

    public function test_a_seller_not_yet_allowed_to_ship_their_own_falls_back_to_digikala_shipping(): void
    {
        $this->mapSection();
        $listing = DigikalaListing::query()->create(['product_id' => $this->shoe->id, 'status' => 'submitted', 'dk_product_id' => 9900]);
        $sizes = $this->shoe->variants->pluck('size_value')->map(fn ($s, $i) => ['id' => 300 + $i, 'titleFa' => (string) $s, 'titleEn' => (string) $s])->values()->all();
        $asked = [];

        Http::fake([
            '*/variants/creation/themes/*' => Http::response(['status' => 'ok', 'data' => ['items' => $sizes, 'pager' => ['total_pages' => 1]]]),
            '*/variants/creation/9900' => function (Request $r) use (&$asked) {
                if ($r->method() === 'GET') {
                    return Http::response(['status' => 'ok', 'data' => ['global_error_message' => '', 'themes' => [['id' => 7, 'themeType' => 'sized']]]]);
                }
                $asked[] = $r['shipping_type'];

                return $r['shipping_type'] === 'seller'
                    ? Http::response(['status' => 'error', 'errors' => ['shipping_type' => ['ارسال توسط فروشنده برای شما فعال نیست']]], 400)
                    : Http::response(['status' => 'ok', 'data' => ['id' => 1000 + count($asked)]]);
            },
        ]);

        app(FollowUp::class)->run();

        $listing->refresh();
        $this->assertSame('live', $listing->status);
        $this->assertGreaterThan(0, $listing->sizes()->count());
        // Seller asked once; every size after it goes straight to Digikala shipping.
        $this->assertSame('seller', $asked[0]);
        $this->assertSame(1, count(array_filter($asked, fn ($s) => $s === 'seller')));
        $this->assertStringContainsString('ارسال توسط دیجی‌کالا', (string) $listing->note);
    }

    public function test_a_product_still_under_review_is_left_waiting(): void
    {
        $listing = DigikalaListing::query()->create(['product_id' => $this->shoe->id, 'status' => 'submitted', 'dk_product_id' => 9900]);

        Http::fake(['*/variants/creation/9900' => Http::response(['status' => 'ok', 'data' => ['global_error_message' => 'کالای موردنظر در وضعیت تایید شده نیست']])]);

        app(FollowUp::class)->run();

        $this->assertSame('submitted', $listing->fresh()->status);
        $this->assertStringContainsString('تایید', (string) $listing->fresh()->note);
    }

    public function test_a_per_product_price_is_typed_in_toman(): void
    {
        $this->actingAs($this->staff, 'web')
            ->post("/admin/digikala/products/{$this->shoe->getRouteKey()}/price", ['price_override' => '۲٬۵۰۰٬۰۰۰'])
            ->assertSessionHasNoErrors();

        $this->assertSame(25_000_000, DigikalaListing::query()->where('product_id', $this->shoe->id)->value('price_override'));
    }

    public function test_nothing_calls_digikala_without_a_token(): void
    {
        config(['services.digikala.token' => null]);

        $this->actingAs($this->staff, 'web')->post('/admin/digikala/follow-up')->assertRedirect();
        Http::assertNothingSent();
    }
}
