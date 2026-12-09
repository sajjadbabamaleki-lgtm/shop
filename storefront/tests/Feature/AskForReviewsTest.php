<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Order;
use App\Models\Product;
use App\Models\ShippingMethod;
use App\Support\Reviews\AskForReviews;
use App\Support\Reviews\ReviewLink;
use App\Support\Sms\Sender;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\BranchSeeder;
use Database\Seeders\CatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * «What did you think of the shoe?» — once per delivered order, three days
 * after, never for an old order, never while the pattern is unset; and the
 * short link opens that shoe's comment form and nothing else.
 */
class AskForReviewsTest extends TestCase
{
    use RefreshDatabase;

    private object $box;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([BranchSeeder::class, CatalogueSeeder::class]);
        app(TenantContext::class)->set(Branch::central());
        $this->withoutDefer();

        config(['services.sms.patterns' => ['review' => '100009']]);

        $this->box = new class implements Sender
        {
            public array $sent = [];

            public function send(string $phone, string $message, array $args = [], string $purpose = self::CODE): void
            {
                $this->sent[] = compact('phone', 'message', 'args', 'purpose');
            }
        };

        $this->app->instance(Sender::class, $this->box);
    }

    private function delivered(int $daysAgo): Order
    {
        $variant = Product::where('slug', 'nike-v2k-run')->firstOrFail()->defaultVariant;

        $this->post('/cart', ['variant' => $variant->id]);
        $this->post('/checkout', [
            'name' => 'سجاد', 'phone' => '09123456789', 'address' => 'تهران، خیابان آزادی',
            'shipping_method_id' => ShippingMethod::query()->value('id'),
        ]);

        $order = Order::latest('id')->firstOrFail();
        $order->forceFill(['status' => Order::DELIVERED, 'actual_delivered_at' => now()->subDays($daysAgo)])->saveQuietly();
        $this->box->sent = [];

        return $order;
    }

    public function test_a_buyer_is_asked_once_three_days_after_delivery(): void
    {
        $order = $this->delivered(4);

        $this->assertSame(1, app(AskForReviews::class)->run());
        $this->assertSame(0, app(AskForReviews::class)->run(), 'Asked twice.');

        [$sms] = $this->box->sent;
        $this->assertSame(Sender::REVIEW, $sms['purpose']);
        $this->assertSame('09123456789', $sms['phone']);
        $this->assertSame(['سجاد'], $sms['args']);
        // Melipayamak refuses a link without a starred eNamad (pattern 612959,
        // 2026-12-09): no address of any kind in the text.
        $this->assertStringNotContainsString('vikyplus.ir', $sms['message']);
        $this->assertStringNotContainsString('http', $sms['message']);
        $this->assertStringContainsString('«نظر بدهید»', $sms['message']);
        $this->assertLessThanOrEqual(40, strlen(ReviewLink::code($order)), 'An SMS value is cut at forty characters.');
        $this->assertNotNull($order->fresh()->review_asked_at);
    }

    public function test_too_soon_too_old_or_switched_off_sends_nothing(): void
    {
        $soon = $this->delivered(1);
        $old = $this->delivered(45);

        $this->assertSame(0, app(AskForReviews::class)->run());

        $late = $this->delivered(5);
        config(['services.sms.patterns' => ['review' => null]]);

        $this->assertSame(0, app(AskForReviews::class)->run());
        $this->assertNull($late->fresh()->review_asked_at, 'Off must not use up the one ask.');
        $this->assertSame([], $this->box->sent);
        $this->assertNull($soon->fresh()->review_asked_at);
        $this->assertNull($old->fresh()->review_asked_at);
    }

    public function test_a_delivered_order_offers_its_shoe_at_its_comment_form_and_an_open_one_does_not(): void
    {
        $order = $this->delivered(4);
        $form = url('/products/nike-v2k-run').'#vp-pdp-talk';

        app(TenantContext::class)->forget();
        $this->get('/orders/'.$order->number)->assertOk()
            ->assertSee('نظر بدهید', false)
            ->assertSee($form, false);

        $order->forceFill(['status' => Order::SHIPPED])->saveQuietly();
        app(TenantContext::class)->forget();
        $this->get('/orders/'.$order->number)->assertOk()->assertDontSee('نظر بدهید', false);
    }

    public function test_the_link_opens_the_shoe_at_its_comments_and_refuses_a_forged_code(): void
    {
        $order = $this->delivered(4);
        app(TenantContext::class)->forget();

        $this->get('/r/'.ReviewLink::code($order))
            ->assertRedirect(url('/products/nike-v2k-run').'#vp-pdp-talk');

        $forged = base_convert((string) $order->id, 10, 36).'-aaaaaa';
        $this->get('/r/'.$forged)->assertRedirect('/');
        $this->get('/r/not-a-code')->assertRedirect('/');
    }
}
