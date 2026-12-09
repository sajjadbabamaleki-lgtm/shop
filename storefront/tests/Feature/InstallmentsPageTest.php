<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Product;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\BranchSeeder;
use Database\Seeders\CatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * «خرید قسطی»: a page for the people who search for it, its questions sent
 * as FAQPage, linked from every product page and listed in the sitemap — and
 * no instalment figure written anywhere, because the gateways print their own.
 */
class InstallmentsPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([BranchSeeder::class, CatalogueSeeder::class]);
    }

    public function test_the_page_names_both_lenders_and_sends_its_questions_to_google(): void
    {
        $html = $this->get('/installments')->assertOk()->getContent();

        $this->assertStringContainsString('<title>خرید قسطی کفش و کتونی با اسنپ‌پی و ترب‌پی | ویکی پلاس</title>', $html);
        $this->assertStringContainsString('"@type":"FAQPage"', $html);
        $this->assertStringContainsString('چند قسط می‌شود و مبلغ هر قسط چقدر است؟', $html);
        $this->assertDoesNotMatchRegularExpression('~(?<!\p{L})اصل(?!\p{L})~u', strip_tags($html), 'the shop never writes «اصل»');
        $this->assertDoesNotMatchRegularExpression('~\d[\d٬,]*\s*تومان|[۰-۹][۰-۹٬]*\s*تومان~u', strip_tags($html), 'no instalment figure of our own');
    }

    public function test_every_product_page_points_to_it(): void
    {
        app(TenantContext::class)->set(Branch::central());
        $product = Product::query()->where('status', 'active')->firstOrFail();
        app()->forgetInstance(TenantContext::class);

        $this->get(route('product', $product))->assertOk()
            ->assertSee('امکان خرید قسطی با اسنپ‌پی و ترب‌پی')
            ->assertSee(url('/installments'), false);
    }

    public function test_it_is_in_the_sitemap(): void
    {
        $this->get('/sitemap.xml')->assertOk()->assertSee('/installments', false);
    }
}
