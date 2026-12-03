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
}
