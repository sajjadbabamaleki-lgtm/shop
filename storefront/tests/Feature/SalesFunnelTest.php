<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\BranchInventory;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Role;
use App\Models\ShippingMethod;
use App\Models\User;
use App\Support\Checkout\SettleOrder;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\BranchSeeder;
use Database\Seeders\CatalogueSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * «قیف فروش» — basket, order, gateway, paid.
 *
 * The first step is the one that needed a new record: `cart_items` forgets a
 * line when it is ordered, so these tests place an order and then check the
 * basket it came from is still counted.
 */
class SalesFunnelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RolesAndPermissionsSeeder::class, BranchSeeder::class, CatalogueSeeder::class]);
        app(TenantContext::class)->set(Branch::central());
        BranchInventory::query()->update(['stock_on_hand' => 10]);
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::where('slug', Role::ADMIN)->firstOrFail());

        return $user->fresh();
    }

    private function basket(string $slug = 'nike-v2k-run'): void
    {
        $variant = Product::where('slug', $slug)->firstOrFail()->defaultVariant;
        $this->post('/cart', ['variant' => $variant->id]);
    }

    private function place(): Order
    {
        $this->post('/checkout', [
            'name' => 'مشتری',
            'phone' => '09121112233',
            'address' => 'نشانی',
            'shipping_method_id' => ShippingMethod::where('name', 'پست پیشتاز')->firstOrFail()->id,
        ]);

        return Order::latest('id')->firstOrFail();
    }

    public function test_a_basket_is_remembered_after_it_becomes_an_order(): void
    {
        $this->basket();
        $this->basket(); // the same size twice is one intention
        $this->place();

        $this->assertSame(0, DB::table('cart_items')->count(), 'ordering empties the basket');
        $this->assertSame(1, DB::table('basket_adds')->count());
    }

    public function test_the_four_steps_and_the_gateways(): void
    {
        // Two baskets, both ordered; one went to the gateway and paid, one
        // went and never came back.
        $this->basket();
        $paid = $this->place();
        Payment::create(['order_id' => $paid->id, 'gateway' => 'zarinpal', 'authority' => 'A1', 'amount' => $paid->grand_total, 'status' => Payment::PAID, 'paid_at' => now()]);
        app(SettleOrder::class)->paid($paid);

        $this->flushSession();
        $this->basket('nike-v2k-run');
        $gone = $this->place();
        $stale = Payment::create(['order_id' => $gone->id, 'gateway' => 'snapppay', 'authority' => 'B1', 'amount' => $gone->grand_total, 'status' => Payment::PENDING]);
        $stale->forceFill(['created_at' => now()->subHour()])->save();

        // A third basket that never became an order.
        $this->flushSession();
        $this->basket('nike-v2k-run');

        $this->actingAs($this->admin())->get('/admin/reports/funnel')
            ->assertOk()
            ->assertSeeInOrder(['سبد خرید', fa_number(3), 'ثبت سفارش', fa_number(2), 'رفتن به درگاه', fa_number(2), 'پرداخت', fa_number(1)], false)
            ->assertSee('زرین‌پال', false)
            ->assertSee('اسنپ‌پی', false)
            ->assertSee('بیشتر به سبد رفتند', false)
            ->assertSee('کتونی نایک وی۲کی ران', false);
    }

    public function test_a_refusal_is_quoted_in_the_gateways_own_words(): void
    {
        $this->basket();
        $order = $this->place();
        Payment::create(['order_id' => $order->id, 'gateway' => 'zarinpal', 'authority' => 'C1', 'amount' => $order->grand_total, 'status' => Payment::FAILED, 'failure' => '-14: دامنه ثبت نشده']);

        $this->actingAs($this->admin())->get('/admin/reports/funnel?range=7')
            ->assertOk()
            ->assertSee('-14: دامنه ثبت نشده', false);
    }

    public function test_the_period_leaves_older_orders_out(): void
    {
        $this->basket();
        $this->place();
        DB::table('orders')->update(['placed_at' => now()->subDays(40)]);
        DB::table('basket_adds')->update(['created_at' => now()->subDays(40)]);

        $this->actingAs($this->admin())->get('/admin/reports/funnel?range=30')
            ->assertOk()
            ->assertDontSee('کتونی نایک وی۲کی ران', false);

        $this->actingAs($this->admin())->get('/admin/reports/funnel?range=90')
            ->assertOk()
            ->assertSee('کتونی نایک وی۲کی ران', false);
    }

    public function test_it_is_in_the_panel_and_closed_to_the_public(): void
    {
        $this->get('/admin/reports/funnel')->assertRedirect();

        $this->actingAs($this->admin())->get('/admin')
            ->assertSee(route('admin.funnel'), false)
            ->assertSee('قیف فروش', false);
    }

    public function test_an_order_marked_as_a_test_leaves_every_figure_but_stays_listed(): void
    {
        $this->basket();
        $order = $this->place();
        app(SettleOrder::class)->paid($order);
        $admin = $this->admin();

        $this->actingAs($admin)->get('/admin/reports')->assertSee(toman($order->grand_total), false);

        $this->actingAs($admin)->post("/admin/orders/{$order->number}/test", ['is_test' => '1'])
            ->assertRedirect(route('admin.order', $order));

        $this->assertTrue($order->fresh()->is_test);
        $this->assertSame(Order::PAID, $order->fresh()->status, 'only the flag moves');

        $this->actingAs($admin)->get('/admin/reports')
            ->assertOk()
            ->assertDontSee('کتونی نایک وی۲کی ران', false);
        $this->actingAs($admin)->get('/admin/reports/funnel')
            ->assertOk()
            ->assertSeeInOrder(['ثبت سفارش', fa_number(0)], false);
        $this->actingAs($admin)->get('/admin')
            ->assertOk()
            ->assertDontSee(toman($order->grand_total).'<small', false);
        $this->actingAs($admin)->get('/admin/orders')
            ->assertSee($order->number, false)
            ->assertSee('تستی', false);
        $this->actingAs($admin)->get("/admin/orders/{$order->number}")
            ->assertSee('برداشتن علامت تستی', false);

        $this->actingAs($admin)->post("/admin/orders/{$order->number}/test", ['is_test' => '0']);
        $this->assertFalse($order->fresh()->is_test);
        $this->actingAs($admin)->get('/admin/reports')->assertSee(toman($order->grand_total), false);
    }

    public function test_marking_a_test_order_needs_the_orders_permission(): void
    {
        $this->basket();
        $order = $this->place();

        $this->post("/admin/orders/{$order->number}/test", ['is_test' => '1'])->assertRedirect();
        $this->assertFalse($order->fresh()->is_test);
    }
}
