<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Role;
use App\Models\User;
use App\Models\Variant;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\BranchSeeder;
use Database\Seeders\CatalogueSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 2026-12-02: «تعیین وضعیت سفارش‌ها» (every order of the last day, two days
 * or week, grouped by day, with the product and its colour, the customer, the
 * size and the address), the order's exact time on its screen, and a tracking
 * code that cannot be longer than 24 digits.
 */
class OrderStatusSheetTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RolesAndPermissionsSeeder::class, BranchSeeder::class, CatalogueSeeder::class]);
        $this->branch = Branch::central();
    }

    private function admin(): User
    {
        $user = User::firstOrCreate(['email' => 'sheet@vikyplus.test'], ['name' => 'مدیر', 'password' => 'secret']);

        if ($user->roles()->count() === 0) {
            $user->roles()->attach(Role::where('slug', Role::ADMIN)->sole());
        }

        return $user;
    }

    private function order(string $name, \DateTimeInterface $placed, string $title = 'کتونی نایک وی تو کی رنگ نقره ای'): Order
    {
        $customer = Customer::firstOrCreate(['phone' => '09121110000'], ['is_active' => true]);

        return app(TenantContext::class)->forBranch($this->branch, function () use ($customer, $name, $placed, $title): Order {
            $order = Order::create([
                'branch_id' => $this->branch->id,
                'customer_id' => $customer->id,
                'number' => 'VP-'.mt_rand(100000, 999999),
                'status' => Order::PLACED,
                'payment_status' => 'unpaid',
                'subtotal' => 600_000, 'discount_total' => 0, 'shipping_total' => 0, 'grand_total' => 600_000,
                'contact_name' => $name,
                'contact_phone' => '09121110000',
                'province' => 'اصفهان', 'city' => 'کاشان',
                'address' => 'خیابان امیرکبیر، کوچه ۱۲',
                'postal_code' => '8715913456',
                'placed_at' => $placed,
            ]);

            $order->items()->create([
                'variant_id' => Variant::firstOrFail()->id,
                'product_title' => $title,
                'sku' => 'T-1', 'size_value' => '38',
                'unit_price' => 600_000, 'quantity' => 1, 'line_total' => 600_000,
            ]);

            return $order;
        });
    }

    public function test_the_sheet_lists_the_window_with_name_colour_size_and_address(): void
    {
        $this->order('سارا رضایی', now()->subHours(3));
        $this->order('مریم احمدی', now()->subDays(4));

        $this->actingAs($this->admin(), 'web')
            ->get('/admin/orders/status-sheet')
            ->assertOk()
            ->assertSee('تعیین وضعیت سفارش‌ها')
            ->assertSee('سارا رضایی')
            ->assertSee('کتونی نایک وی تو کی رنگ نقره ای')
            ->assertSee('۳۸')
            ->assertSee('خیابان امیرکبیر، کوچه ۱۲')
            ->assertDontSee('مریم احمدی');

        $this->actingAs($this->admin(), 'web')
            ->get('/admin/orders/status-sheet?days=7')
            ->assertOk()
            ->assertSee('سارا رضایی')
            ->assertSee('مریم احمدی');
    }

    public function test_an_unknown_window_falls_back_to_the_last_day(): void
    {
        $this->order('مریم احمدی', now()->subDays(4));

        $this->actingAs($this->admin(), 'web')
            ->get('/admin/orders/status-sheet?days=30')
            ->assertOk()
            ->assertSee('۲۴ ساعت اخیر')
            ->assertDontSee('مریم احمدی');
    }

    public function test_the_order_screen_says_when_to_the_minute(): void
    {
        $order = $this->order('سارا رضایی', now());

        $this->actingAs($this->admin(), 'web')
            ->get('/admin/orders/'.$order->number)
            ->assertOk()
            ->assertSee('زمان ثبت سفارش:', false)
            ->assertSee(fa_moment($order->placed_at), false);
    }

    public function test_a_tracking_code_is_digits_and_at_most_twenty_four(): void
    {
        $order = $this->order('سارا رضایی', now());
        $admin = $this->admin();

        $this->actingAs($admin, 'web')
            ->post('/admin/orders/'.$order->number.'/note', ['tracking_number' => str_repeat('1', 25)])
            ->assertSessionHasErrors('tracking_number');
        $this->assertNull($order->fresh()->tracking_number);

        $this->actingAs($admin, 'web')
            ->post('/admin/orders/'.$order->number.'/note', ['tracking_number' => 'ABC123'])
            ->assertSessionHasErrors('tracking_number');

        // Persian digits are folded to Latin; 24 is accepted.
        $this->actingAs($admin, 'web')
            ->post('/admin/orders/'.$order->number.'/note', ['tracking_number' => '۱۲۳۴۵۶۷۸۹۰۱۲۳۴۵۶۷۸۹۰۱۲۳۴'])
            ->assertSessionHasNoErrors();
        $this->assertSame('123456789012345678901234', $order->fresh()->tracking_number);

        $this->actingAs($admin, 'web')
            ->get('/admin/orders/'.$order->number)
            ->assertSee('maxlength="24"', false);
    }
}
