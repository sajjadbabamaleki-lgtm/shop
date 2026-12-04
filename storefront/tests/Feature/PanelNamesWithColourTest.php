<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\BranchSeeder;
use Database\Seeders\CatalogueSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * «رنگ ها روی کفش ها رفته اما چرا تو پنل ادمین کنار اسم کتونی نرفته» — the
 * panel names a shoe the way the shop does, with its colour and without the
 * word «رنگ» in front of it (2026-12-03).
 */
class PanelNamesWithColourTest extends TestCase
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

        $product = Product::where('slug', 'new-balance-530')->firstOrFail();
        $product->variants()->update(['display_color' => 'سفید مشکی']);
        $product->forceFill(['title' => 'کتونی نیوبالانس'])->save();
    }

    public function test_the_catalogue_inventory_and_pricing_screens_name_the_colour(): void
    {
        foreach (['/admin/catalogue', '/admin/inventory', '/admin/pricing'] as $path) {
            $this->actingAs($this->staff, 'web')->get($path)->assertOk()
                ->assertSee('کتونی نیوبالانس سفید مشکی')
                ->assertDontSee('کتونی نیوبالانس رنگ سفید مشکی');
        }
    }

    public function test_a_title_that_says_colour_reads_without_the_word(): void
    {
        $product = Product::where('slug', 'new-balance-530')->firstOrFail();
        $product->forceFill(['title' => 'کتونی نیوبالانس رنگ سفید مشکی'])->save();

        $this->assertSame('کتونی نیوبالانس سفید مشکی', $product->fresh()->displayName());
        $this->assertSame('کتونی نیوبالانس رنگ سفید مشکی', $product->fresh()->title, 'the stored title is not rewritten');
    }

    /**
     * «پوما ها و جردن های گردن A … خودم از قبل رنگاشونو زدم اما تو باز برای
     * اونها رنگ زدی»: a name the shop already wrote a colour into is left
     * alone, even when its words differ from the size's own colour.
     */
    public function test_a_name_the_shop_coloured_itself_gets_no_second_colour(): void
    {
        $product = Product::where('slug', 'new-balance-530')->firstOrFail();
        $product->variants()->update(['display_color' => 'سفید و مشکی']);
        $product->forceFill(['title' => 'کتونی پوما اسپید کت مشکی سفید'])->save();
        $product = $product->fresh();

        $this->assertSame('کتونی پوما اسپید کت مشکی سفید', $product->displayName());
        $this->assertSame('پوما اسپید کت مشکی سفید', $product->cardNameWithColour());

        $product->forceFill(['title' => 'کتونی جردن گردن A سرمه‌ای'])->save();
        $this->assertSame('کتونی جردن گردن A سرمه‌ای', $product->fresh()->displayName());

        $this->get('/products')->assertOk()->assertDontSee('سرمه‌ای سفید و مشکی');
    }

    public function test_a_name_with_no_colour_still_gets_one(): void
    {
        $product = Product::where('slug', 'new-balance-530')->firstOrFail();

        $this->assertSame('کتونی نیوبالانس سفید مشکی', $product->fresh()->displayName());
        $this->assertSame('نیوبالانس سفید مشکی', $product->fresh()->cardNameWithColour());
    }
}
