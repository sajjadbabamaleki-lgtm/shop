<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\BranchInventory;
use App\Models\BranchUser;
use App\Models\Cart;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Support\Branches\BranchOpener;
use App\Support\Checkout\PlaceOrder;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\BranchSeeder;
use Database\Seeders\CatalogueSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The inventory screen, one card per shoe.
 *
 * «گزینه ای باشه که محصول به صورت گروهی تمام سایزهاش رو بتونم موجود کنم … تمام
 * سایزهاشو ۲۰ عدد مثلا یا هر عددی که خواستم افزایش یا کاهش بدم» and «باید خود
 * کفش هم اونجا عکسش باشه و قابلیت کلیک کردن روش که به سایت بره».
 *
 * Most of this is about what the bulk change must *not* do: touch another
 * shoe, touch another branch, dip under what orders hold, or skip the ledger.
 */
class InventoryByShoeTest extends TestCase
{
    use RefreshDatabase;

    private Branch $shiraz;

    private TenantContext $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RolesAndPermissionsSeeder::class, BranchSeeder::class, CatalogueSeeder::class]);

        $this->tenant = app(TenantContext::class);
        $this->shiraz = app(BranchOpener::class)->open('shiraz', 'ویکی پلاس شیراز', openingStock: 3);
    }

    private function staff(Branch $branch, string $role = Role::FRANCHISE_MANAGER): User
    {
        $user = User::factory()->create();

        $this->tenant->forBranch($branch, fn () => BranchUser::create([
            'branch_id' => $branch->id,
            'user_id' => $user->id,
            'role_id' => Role::where('slug', $role)->firstOrFail()->id,
        ]));

        return $user->fresh();
    }

    /** @return array<int, int> shelf id ⇒ stock_on_hand, for one shoe at one branch */
    private function shelves(Branch $branch, Product $product): array
    {
        return $this->tenant->forBranch($branch, fn () => BranchInventory::query()
            ->whereIn('variant_id', $product->variants()->pluck('id'))
            ->orderBy('id')
            ->pluck('stock_on_hand', 'id')
            ->all());
    }

    public function test_every_size_of_one_shoe_goes_up_by_the_same_number(): void
    {
        $shoe = Product::where('slug', 'nike-v2k-run')->firstOrFail();
        $other = Product::where('slug', '!=', 'nike-v2k-run')->firstOrFail();
        $before = $this->shelves($this->shiraz, $shoe);
        $otherBefore = $this->shelves($this->shiraz, $other);
        $centralBefore = $this->shelves(Branch::central(), $shoe);

        $this->assertGreaterThan(1, count($before), 'the fixture needs a shoe with several sizes');

        $this->actingAs($this->staff($this->shiraz))->post('/admin/inventory/bulk', [
            'product' => $shoe->id,
            'direction' => 'up',
            // Typed the way the panel is typed: Persian digits.
            'amount' => '۲۰',
        ])->assertRedirect(route('admin.inventory').'#vp-inv-'.$shoe->id)
            ->assertSessionHas('status');

        foreach ($this->shelves($this->shiraz, $shoe) as $id => $onHand) {
            $this->assertSame($before[$id] + 20, $onHand);
        }

        $this->assertSame($otherBefore, $this->shelves($this->shiraz, $other), 'another shoe is untouched');
        $this->assertSame($centralBefore, $this->shelves(Branch::central(), $shoe), 'another branch is untouched');

        // Every size is a movement in the ledger, as a count would be.
        $this->tenant->forBranch($this->shiraz, function () use ($shoe, $before) {
            $moves = InventoryMovement::whereIn('variant_id', $shoe->variants()->pluck('id'))
                ->where('type', 'adjustment')
                ->get();

            $this->assertCount(count($before), $moves);
            $this->assertTrue($moves->every(fn ($m) => $m->quantity === 20));
        });
    }

    /**
     * Twenty off a shelf of three is not twenty pairs gone: the size goes
     * down to what orders hold and the message says so.
     */
    public function test_a_decrease_stops_at_what_orders_hold(): void
    {
        $shoe = Product::where('slug', 'nike-v2k-run')->firstOrFail();

        $reservedVariant = $this->tenant->forBranch($this->shiraz, function () use ($shoe) {
            $variant = $shoe->defaultVariant;
            $cart = Cart::create(['branch_id' => $this->shiraz->id, 'token' => Str::random(40)]);
            $cart->items()->create(['variant_id' => $variant->id, 'quantity' => 1]);
            app(PlaceOrder::class)($cart->load('items.variant'), [
                'name' => 'مشتری', 'phone' => '09121112233', 'address' => 'یک نشانی',
            ]);

            return $variant;
        });

        $this->actingAs($this->staff($this->shiraz))->post('/admin/inventory/bulk', [
            'product' => $shoe->id,
            'direction' => 'down',
            'amount' => '20',
        ])->assertSessionHas('status', fn ($s) => str_contains($s, 'سفارش‌ها نگه داشته‌اند'));

        $this->tenant->forBranch($this->shiraz, function () use ($shoe, $reservedVariant) {
            foreach (BranchInventory::whereIn('variant_id', $shoe->variants()->pluck('id'))->get() as $shelf) {
                $this->assertSame($shelf->stock_reserved, $shelf->stock_on_hand);
                $this->assertSame($shelf->variant_id === $reservedVariant->id ? 1 : 0, $shelf->stock_on_hand);
            }
        });
    }

    public function test_staff_who_may_not_count_the_shelf_may_not_move_it_in_bulk(): void
    {
        $shoe = Product::where('slug', 'nike-v2k-run')->firstOrFail();
        $before = $this->shelves($this->shiraz, $shoe);

        $this->actingAs($this->staff($this->shiraz, Role::FRANCHISE_STAFF))->post('/admin/inventory/bulk', [
            'product' => $shoe->id, 'direction' => 'up', 'amount' => '5',
        ]);

        $this->assertSame($before, $this->shelves($this->shiraz, $shoe));
    }

    public function test_nonsense_amounts_are_refused(): void
    {
        $shoe = Product::where('slug', 'nike-v2k-run')->firstOrFail();
        $before = $this->shelves($this->shiraz, $shoe);
        $user = $this->staff($this->shiraz);

        foreach (['', '0', 'بیست', '5000'] as $amount) {
            $this->actingAs($user)->post('/admin/inventory/bulk', [
                'product' => $shoe->id, 'direction' => 'up', 'amount' => $amount,
            ])->assertSessionHasErrors('amount');
        }

        $this->assertSame($before, $this->shelves($this->shiraz, $shoe));
    }

    /**
     * The photograph is on the screen and opens the shoe on the shop, and the
     * shoe's sizes sit under it with the bulk form beside them.
     */
    public function test_each_shoe_carries_its_photograph_linked_to_the_shop(): void
    {
        $shoe = Product::where('slug', 'nike-v2k-run')->with('media')->firstOrFail();

        $page = $this->actingAs($this->staff($this->shiraz))->get('/admin/inventory')->assertOk();

        $page->assertSee('id="vp-inv-'.$shoe->id.'"', false)
            ->assertSee(asset($shoe->primaryMedia()->path), false)
            ->assertSee('/shiraz/products/'.$shoe->slug, false)
            ->assertSee('تغییرات گروهی روی همهٔ سایزها')
            ->assertSee(route('admin.inventory.bulk'), false);
    }
}
