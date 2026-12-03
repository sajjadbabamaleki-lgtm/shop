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

    private function order(string $name, \DateTimeInterface $placed, string $title = 'کتونی نایک وی تو کی رنگ نقره ای', string $state = 'confirmed'): Order
    {
        $customer = Customer::firstOrCreate(['phone' => '09121110000'], ['is_active' => true]);

        return app(TenantContext::class)->forBranch($this->branch, function () use ($customer, $name, $placed, $title, $state): Order {
            $order = Order::create([
                'branch_id' => $this->branch->id,
                'customer_id' => $customer->id,
                'number' => 'VP-'.mt_rand(100000, 999999),
                'status' => $state === 'shipped' ? Order::SHIPPED : Order::PLACED,
                'payment_status' => 'unpaid',
                'confirmed_at' => $state === 'unconfirmed' ? null : $placed,
                'actual_shipped_at' => $state === 'shipped' ? now() : null,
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
            ->get('/admin/orders/status-sheet?days=1')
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

    /**
     * «فقط تأیید شدن و ارسال نشدن»: a sent order and one nobody confirmed are
     * not on the sheet; an old unsent one stays on it, day after day, and the
     * orders screen says how many there are until there are none.
     */
    public function test_only_confirmed_unsent_orders_and_they_keep_coming_back(): void
    {
        $this->order('سارا رضایی', now()->subHours(2));
        $this->order('ارسال‌شده', now()->subHours(3), state: 'shipped');
        $this->order('تأییدنشده', now()->subHours(4), state: 'unconfirmed');
        $this->order('ده روز منتظر', now()->subDays(10));

        $this->actingAs($this->admin(), 'web')
            ->get('/admin/orders/status-sheet')
            ->assertOk()
            ->assertSee('سارا رضایی')
            ->assertSee('ده روز منتظر')
            ->assertSee('۱۰ روز منتظر')
            ->assertDontSee('ارسال‌شده')
            ->assertDontSee('تأییدنشده');

        $this->actingAs($this->admin(), 'web')
            ->get('/admin/orders')
            ->assertOk()
            ->assertSee('۲ سفارش تأییدشده هنوز ارسال نشده است', false)
            ->assertSee('۱ تا بیش از ۲۴ ساعت', false);
    }

    public function test_an_unknown_window_falls_back_to_the_last_day(): void
    {
        $this->order('مریم احمدی', now()->subDays(4));

        $this->actingAs($this->admin(), 'web')
            ->get('/admin/orders/status-sheet?days=30')
            ->assertOk()
            ->assertSee('همهٔ ارسال‌نشده‌ها')
            ->assertSee('مریم احمدی');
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

    public function test_a_tracking_code_is_letters_and_digits_and_at_most_twenty_four(): void
    {
        $order = $this->order('سارا رضایی', now());
        $admin = $this->admin();

        $this->actingAs($admin, 'web')
            ->post('/admin/orders/'.$order->number.'/note', ['tracking_number' => str_repeat('1', 25)])
            ->assertSessionHasErrors('tracking_number');
        $this->assertNull($order->fresh()->tracking_number);

        // Tipax codes carry Latin letters: accepted, upper-cased. Persian
        // letters or punctuation are not a code.
        $this->actingAs($admin, 'web')
            ->post('/admin/orders/'.$order->number.'/note', ['tracking_number' => 'tpx-12ab'])
            ->assertSessionHasNoErrors();
        $this->assertSame('TPX12AB', $order->fresh()->tracking_number);

        $this->actingAs($admin, 'web')
            ->post('/admin/orders/'.$order->number.'/note', ['tracking_number' => 'کد۱۲۳'])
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

    /**
     * «اگر یک بار خروجیشو گرفته باشیم … برامون بنویسه»: a printed label says
     * so the next time it is opened, and so do the order screen and the status
     * sheet. Opening the label is not printing it.
     */
    public function test_a_label_printed_once_warns_the_next_time(): void
    {
        $order = $this->order('سارا رضایی', now());
        $admin = $this->admin();

        $this->actingAs($admin, 'web')->get('/admin/orders/'.$order->number.'/label')
            ->assertOk()
            ->assertDontSee('قبلاً', false)
            ->assertSee('afterprint', false);
        $this->assertSame(0, (int) $order->fresh()->label_print_count, 'opening the label counted as printing it');

        $this->actingAs($admin, 'web')->postJson('/admin/orders/'.$order->number.'/label/printed')->assertOk()->assertJson(['count' => 1]);
        $this->actingAs($admin, 'web')->postJson('/admin/orders/'.$order->number.'/label/printed')->assertOk()->assertJson(['count' => 2]);

        $fresh = $order->fresh();
        $this->assertNotNull($fresh->label_first_printed_at);
        $this->assertTrue($fresh->label_last_printed_at->greaterThanOrEqualTo($fresh->label_first_printed_at));

        $this->actingAs($admin, 'web')->get('/admin/orders/'.$order->number.'/label')
            ->assertOk()
            ->assertSee('این برچسب قبلاً ۲ بار چاپ شده است', false);

        $this->actingAs($admin, 'web')->get('/admin/orders/'.$order->number)
            ->assertSee('برچسب ۲ بار چاپ شده', false);

        $this->actingAs($admin, 'web')->get('/admin/orders/status-sheet')
            ->assertSee('برچسب چاپ شده', false);
    }
}
