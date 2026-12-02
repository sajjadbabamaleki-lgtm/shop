<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Support\Payments\Gateway;
use App\Support\Payments\Gateways;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * `payment:test` — the command that explains a refused gateway.
 *
 * The thing being protected here is not the wording. It is that the command
 * asks ZarinPal **the same question a customer's payment asks** and that it
 * **writes nothing**: a diagnostic that sends a different request can be green
 * while the real one is refused, and a diagnostic that leaves `payments` rows
 * behind turns an evening of debugging into a table of half-finished attempts.
 */
class PaymentTestCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.payment.driver', 'zarinpal');
        config()->set('services.payment.zarinpal.merchant_id', str_repeat('a', 8).'-aaaa-aaaa-aaaa-'.str_repeat('a', 12));
        config()->set('services.payment.zarinpal.sandbox', false);
        config()->set('app.url', 'https://vikyplus.ir');

        $this->app->forgetInstance(Gateway::class);
    }

    /**
     * Every address the command can dial, stubbed — the two IP services with
     * **different answers** on purpose.
     *
     * An unmatched URL in `Http::fake()` is *not* faked: Laravel hands it to
     * the real handler. `outboundIp()` asks اسنپ‌پی's address service before
     * ipify, and only ipify was listed here, so the command reached the open
     * internet from inside the suite. That failed on a GitHub runner and
     * nowhere else: a runner can reach the service, so it printed the
     * runner's own address; this container's proxy refuses it, so the call
     * threw, `outboundIp()` caught it, and the ipify stub answered. Green
     * here, red there, and the code identical.
     *
     * The two answers differ because that is what gives the assertion teeth:
     * the test names اسنپ‌پی's address, so it can only pass if the first
     * service was the one asked and its answer was the one printed. Stubbing
     * both with the same address would go green again the moment a real call
     * slipped back in.
     *
     * `preventStrayRequests()` is here for the rest of the command and not
     * for this: `outboundIp()` catches `Throwable`, so a stray inside it is
     * swallowed exactly as a refused proxy was. The stub is the guard.
     */
    private function fake(array $answer): void
    {
        Http::preventStrayRequests();

        Http::fake([
            'whatisip.snapppay.ir/*' => Http::response('your ip is :185.10.10.10'),
            'api.ipify.org' => Http::response('93.93.93.93'),
            '*/pg/v4/payment/request.json' => Http::response($answer),
        ]);
    }

    public function test_it_reports_a_gateway_that_accepts_the_request(): void
    {
        $this->fake(['data' => ['code' => 100, 'authority' => 'A0000000000000000000000000000000001'], 'errors' => []]);

        $this->artisan('payment:test')
            ->expectsOutputToContain('https://payment.zarinpal.com')
            ->expectsOutputToContain('https://vikyplus.ir/checkout/callback')
            ->assertSuccessful();
    }

    /**
     * The refusal this command was written for. «Invalid merchant_id» is one
     * message for two very different causes, so the answer has to name both.
     */
    public function test_it_explains_code_ten_as_both_the_merchant_and_the_ip(): void
    {
        $this->fake(['data' => [], 'errors' => ['code' => -10, 'message' => 'Invalid merchant_id.']]);

        $this->artisan('payment:test')
            ->expectsOutputToContain('-10')
            ->expectsOutputToContain('محدودیت IP')
            ->expectsOutputToContain('185.10.10.10')
            ->assertFailed();
    }

    /** The credential is described, never printed. */
    public function test_it_does_not_print_the_whole_merchant_id(): void
    {
        $this->fake(['data' => ['code' => 100, 'authority' => 'A0000000000000000000000000000000002'], 'errors' => []]);

        $merchant = (string) config('services.payment.zarinpal.merchant_id');

        $this->artisan('payment:test')->doesntExpectOutputToContain($merchant)->assertSuccessful();
    }

    /** It asks ZarinPal exactly what a real payment asks. */
    public function test_it_sends_the_same_request_a_customer_would(): void
    {
        $this->fake(['data' => ['code' => 100, 'authority' => 'A0000000000000000000000000000000003'], 'errors' => []]);

        $this->artisan('payment:test', ['--amount' => 25000])->assertSuccessful();

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), 'payment/request.json')) {
                return false;
            }

            return $request['amount'] === 25000
                && $request['currency'] === 'IRR'
                && $request['callback_url'] === 'https://vikyplus.ir/checkout/callback';
        });
    }

    /**
     * ⛔ **The default amount must clear زرین‌پال's own floor.**
     *
     * It did not, for as long as this command existed: the default was 10,000
     * Rial and زرین‌پال refuse anything under 15,000 with `-9`. So every run
     * against a perfectly healthy gateway printed a red «✗ درخواست را
     * نپذیرفت», and the one screen written to explain a refusal was
     * manufacturing one. Measured on the live app, 2026-10-04.
     */
    public function test_the_default_amount_clears_the_gateways_own_minimum(): void
    {
        $this->fake(['data' => ['code' => 100, 'authority' => 'A0000000000000000000000000000000005'], 'errors' => []]);

        $this->artisan('payment:test')->assertSuccessful();

        Http::assertSent(function ($request): bool {
            if (! str_contains($request->url(), 'payment/request.json')) {
                return false;
            }

            return $request['amount'] >= 15000;
        });
    }

    /**
     * And when somebody asks below it anyway, the answer says whose fault the
     * figure is.
     */
    public function test_a_refusal_about_the_floor_is_not_reported_as_a_broken_gateway(): void
    {
        $this->fake(['data' => [], 'errors' => ['code' => -9, 'message' => 'The amount must be at least 15000']]);

        $this->artisan('payment:test', ['--amount' => 10000])
            ->expectsOutputToContain('این ایرادِ درگاه نیست')
            ->assertFailed();
    }

    /** And it leaves nothing behind. */
    public function test_it_writes_no_payment_row(): void
    {
        $this->fake(['data' => ['code' => 100, 'authority' => 'A0000000000000000000000000000000004'], 'errors' => []]);

        $this->artisan('payment:test')->assertSuccessful();

        $this->assertSame(0, Payment::count(), 'A diagnostic must not leave payment attempts behind.');
    }

    /** With no gateway configured it says which two variables are missing. */
    public function test_it_names_the_variables_when_no_gateway_is_configured(): void
    {
        config()->set('services.payment.driver', 'at-the-door');
        $this->app->forgetInstance(Gateway::class);

        $this->artisan('payment:test')
            ->expectsOutputToContain('PAYMENT_DRIVER=zarinpal')
            ->assertFailed();
    }

    /**
     * «اتصال فروشگاه به اسنپ‌پی برقرار نیست؛ با پشتیبانی تماس بگیر» was all
     * the panel printed for a refused token, 2026-12-02 — the shopper's
     * sentence, the same for an address SnappPay has not whitelisted and a
     * wrong password. The lender's own answer is what tells them apart, and an
     * edge that refuses an address answers a bare 403 with no JSON at all.
     */
    private function refusedSnappPayToken(PromiseInterface $token): void
    {
        config()->set('services.payment.instalments', 'snapppay');
        config()->set('services.payment.snapppay', [
            'base_url' => 'https://api.snapppay.ir',
            'client_id' => 'client-id',
            'client_secret' => 'client-secret',
            'username' => 'merchant',
            'password' => 'merchant-password',
            'commission_type' => 100,
        ]);
        $this->app->forgetInstance(Gateway::class);
        $this->app->forgetInstance(Gateways::class);

        Http::preventStrayRequests();
        Http::fake([
            'whatisip.snapppay.ir/*' => Http::response('your ip is :62.60.220.13'),
            'api.ipify.org' => Http::response('93.93.93.93'),
            '*/pg/v4/payment/request.json' => Http::response(['data' => ['code' => 100, 'authority' => 'A1'], 'errors' => []]),
            'api.snapppay.ir/api/online/v1/oauth/token' => $token,
        ]);
    }

    public function test_a_lender_refusing_this_servers_address_says_so(): void
    {
        $this->refusedSnappPayToken(Http::response('<html><body>Access Denied</body></html>', 403));

        $this->artisan('payment:test')
            // One line carries both, and Laravel lets one written line satisfy
            // only one expectation — so they are asserted as one string.
            ->expectsOutputToContain('HTTP 403 Access Denied')
            ->expectsOutputToContain('لیست مجاز')
            ->expectsOutputToContain('62.60.220.13')
            ->assertFailed();
    }

    public function test_a_lender_refusing_the_password_says_so(): void
    {
        $this->refusedSnappPayToken(Http::response(['error' => 'invalid_grant', 'error_description' => 'Bad credentials'], 400));

        $this->artisan('payment:test')
            ->expectsOutputToContain('invalid_grant')
            ->expectsOutputToContain('رمز عبور پذیرنده')
            ->assertFailed();
    }
}
