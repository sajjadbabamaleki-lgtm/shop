<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\BranchInventory;
use App\Models\DigikalaListing;
use App\Models\DigikalaOrder;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Models\Variant;
use App\Support\Digikala\Orders;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\BranchSeeder;
use Database\Seeders\CatalogueSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Digikala's orders, questions and tickets, worked from this panel — and the
 * one shelf the two shops share.
 */
class DigikalaDeskTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;

    private Variant $size;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RolesAndPermissionsSeeder::class, BranchSeeder::class, CatalogueSeeder::class]);
        app(TenantContext::class)->set(Branch::central());

        $this->staff = User::factory()->create();
        $this->staff->roles()->attach(Role::where('slug', Role::ADMIN)->firstOrFail());
        $this->staff = $this->staff->fresh();

        $product = Product::query()->whereHas('variants')->firstOrFail();
        $this->size = $product->variants()->firstOrFail();
        BranchInventory::query()->where('variant_id', $this->size->id)->update(['stock_on_hand' => 5, 'stock_reserved' => 0]);

        $listing = DigikalaListing::query()->create(['product_id' => $product->id, 'status' => 'live', 'dk_product_id' => 9900]);
        $listing->sizes()->create(['variant_id' => $this->size->id, 'dk_variant_id' => 456, 'sent_price' => 1, 'sent_stock' => 5]);

        config(['services.digikala.token' => 'test-token']);
        Http::preventStrayRequests();
    }

    private function shipment(array $over = [], array $line = []): array
    {
        return array_replace([
            'orderId' => 77, 'shipmentId' => 501, 'orderDate' => '1405/09/23',
            'status' => ['text' => 'pending', 'text_fa' => 'در انتظار'], 'nextStatus' => 'processing',
            'isCancelled' => false, 'customer_name' => 'سارا محمدی', 'customer_phone_number' => '09120000000',
            'customer_address' => 'تهران، ونک', 'customer_postal_code' => '1111111111', 'shippingCost' => 0,
            'itemRejectionOptions' => [['text' => 'عدم موجودی', 'value' => 3]],
            'variants' => [array_replace(['orderItemId' => 9001, 'variantId' => 456, 'title' => 'کتونی', 'size' => '38', 'count' => 2, 'price' => 30_000_000, 'cancellation_status' => false], $line)],
        ], $over);
    }

    private function shelf(): BranchInventory
    {
        return BranchInventory::query()->where('variant_id', $this->size->id)->firstOrFail();
    }

    public function test_a_digikala_order_lands_in_the_panel_and_comes_off_the_shelf_once(): void
    {
        Http::fake(['*/ship-by-seller-orders*' => Http::response(['status' => 'ok', 'data' => ['items' => [$this->shipment()], 'pager' => ['total_pages' => 1]]])]);

        $this->assertSame(1, app(Orders::class)->pull());
        $this->assertSame(0, app(Orders::class)->pull());

        $order = DigikalaOrder::query()->where('shipment_id', 501)->firstOrFail();
        $this->assertSame('سارا محمدی', $order->customer_name);
        $this->assertSame(3, $this->shelf()->stock_on_hand);
        $this->assertSame(1, InventoryMovement::query()->where('reference_type', Orders::REFERENCE)->count());

        $this->actingAs($this->staff, 'web')->get('/admin/digikala/orders')
            ->assertOk()->assertSee('سارا محمدی')->assertSee('مرحلهٔ بعد: در حال آماده‌سازی');

        $this->actingAs($this->staff, 'web')->get('/admin/orders')->assertOk()->assertSee('سفارش دیجی‌کالا منتظر آماده‌سازی است');
    }

    public function test_a_cancel_from_digikala_puts_the_pairs_back(): void
    {
        $orders = app(Orders::class);
        $orders->keep($this->shipment());
        $this->assertSame(3, $this->shelf()->stock_on_hand);

        $orders->keep($this->shipment(['isCancelled' => true]));
        $this->assertSame(5, $this->shelf()->stock_on_hand);

        // Seen again cancelled: nothing moves twice.
        $orders->keep($this->shipment(['isCancelled' => true]));
        $this->assertSame(5, $this->shelf()->stock_on_hand);
    }

    public function test_an_order_the_shelf_cannot_cover_says_so_and_never_touches_reserved_pairs(): void
    {
        BranchInventory::query()->where('variant_id', $this->size->id)->update(['stock_on_hand' => 3, 'stock_reserved' => 2]);

        app(Orders::class)->keep($this->shipment());

        $this->assertSame(2, $this->shelf()->stock_on_hand);
        $this->assertStringContainsString('کافی نبود', (string) DigikalaOrder::query()->value('note'));

        // Restocked later: the short line does not take what arrives.
        BranchInventory::query()->where('variant_id', $this->size->id)->update(['stock_on_hand' => 10]);
        app(Orders::class)->keep($this->shipment());
        $this->assertSame(10, $this->shelf()->stock_on_hand);
    }

    public function test_the_next_step_and_the_tracking_code_go_to_digikala(): void
    {
        $order = DigikalaOrder::query()->create(['shipment_id' => 501, 'next_status' => 'processing']);

        Http::fake([
            '*/update-status' => Http::response(['status' => 'ok', 'data' => []]),
            '*/tracking-code' => Http::response(['status' => 'ok', 'data' => []]),
            '*/ship-by-seller-orders/501' => Http::response(['status' => 'ok', 'data' => $this->shipment(['nextStatus' => 'processed'])]),
        ]);

        $this->actingAs($this->staff, 'web')->post("/admin/digikala/orders/{$order->id}/advance", ['status' => 'processing'])->assertSessionHasNoErrors();
        $this->actingAs($this->staff, 'web')->post("/admin/digikala/orders/{$order->id}/tracking", ['tracking_code' => '۱۲۳۴۵۶'])->assertSessionHasNoErrors();

        Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && $r['order_shipment_id'] === 501 && $r['new_status'] === 'processing');
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/tracking-code') && $r['tracking_codes'][0]['tracking_code'] === '123456');
        $this->assertSame('processed', $order->fresh()->next_status);
        $this->assertSame('123456', $order->fresh()->tracking_code);
    }

    public function test_a_refusal_is_said_and_nothing_is_assumed(): void
    {
        $order = DigikalaOrder::query()->create(['shipment_id' => 501, 'next_status' => 'processing']);
        Http::fake(['*/update-status' => Http::response(['status' => 'error', 'message' => 'وضعیت نامعتبر'], 400)]);

        $this->actingAs($this->staff, 'web')->post("/admin/digikala/orders/{$order->id}/advance", ['status' => 'processing'])
            ->assertSessionHasErrors('digikala');
        $this->assertSame('processing', $order->fresh()->next_status);
    }

    public function test_questions_are_read_and_answered_from_the_panel(): void
    {
        Http::fake([
            '*/questions/answer' => Http::response(['status' => 'ok', 'data' => []]),
            '*/questions*' => Http::response(['status' => 'ok', 'data' => ['items' => [
                ['id' => 12, 'body' => 'سایز ۳۹ دارید؟', 'date' => '2026-12-14', 'user' => 'مینا', 'product' => ['title' => 'کتونی سفید'], 'answer' => null],
            ], 'pager' => ['total_pages' => 1]]]),
        ]);

        $this->actingAs($this->staff, 'web')->get('/admin/digikala/questions')->assertOk()->assertSee('سایز ۳۹ دارید؟');
        $this->actingAs($this->staff, 'web')->post('/admin/digikala/questions/answer', ['question_id' => 12, 'answer' => 'بله موجود است'])->assertSessionHasNoErrors();

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/questions/answer') && $r['question_id'] === 12 && $r['answer'] === 'بله موجود است');
    }

    public function test_tickets_are_read_and_replied_to_from_the_panel(): void
    {
        Http::fake([
            '*/tickets/requests/55/messages*' => function (Request $r) {
                return $r->method() === 'GET'
                    ? Http::response(['status' => 'ok', 'data' => ['items' => [['type' => 'digikala', 'body' => '<p>سلام، بررسی شد</p>', 'created_at' => '2026-12-14T10:00:00+03:30']], 'meta_data' => ['ticketing_request' => ['title' => 'پیگیری', 'is_reply_active' => true]]]])
                    : Http::response(['status' => 'ok', 'data' => ['message' => 'ok']]);
            },
            '*/tickets/requests*' => Http::response(['status' => 'ok', 'data' => ['items' => [['id' => 55, 'request_id' => 'C-1', 'title' => 'پیگیری', 'status' => 'open']]]]),
        ]);

        $this->actingAs($this->staff, 'web')->get('/admin/digikala/tickets')->assertOk()->assertSee('پیگیری');
        $this->actingAs($this->staff, 'web')->get('/admin/digikala/tickets/55')->assertOk()->assertSee('سلام، بررسی شد');
        $this->actingAs($this->staff, 'web')->post('/admin/digikala/tickets/55', ['body' => 'ممنون'])->assertSessionHasNoErrors();

        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r['body'] === 'ممنون');
    }

    public function test_every_size_is_sent_as_shipped_by_the_shop(): void
    {
        $this->actingAs($this->staff, 'web')->get('/admin/digikala')->assertOk()->assertSee('خودمان مستقیم برای مشتری می‌فرستیم');
    }
}
