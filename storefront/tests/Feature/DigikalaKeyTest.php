<?php

namespace Tests\Feature;

use App\Models\DigikalaSetting;
use App\Models\Role;
use App\Models\User;
use App\Support\Digikala\Client;
use Database\Seeders\BranchSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Digikala's «توکن اختصاصی» page asks for an RSA public key and hands the
 * token back locked to it. The pair is made on this server, the private half
 * never leaves it, and what Digikala shows is pasted back and unlocked here.
 */
class DigikalaKeyTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolesAndPermissionsSeeder::class, BranchSeeder::class]);
        $this->staff = User::factory()->create();
        $this->staff->roles()->attach(Role::where('slug', Role::ADMIN)->firstOrFail());
        $this->staff = $this->staff->fresh();
        config(['services.digikala.token' => null]);
    }

    private function makeKey(): string
    {
        $this->actingAs($this->staff, 'web')->post('/admin/digikala/key')->assertRedirect('/admin/digikala');

        return (string) DigikalaSetting::current()->public_key;
    }

    private function lock(string $plain, string $public, int $padding): string
    {
        openssl_public_encrypt($plain, $cipher, $public, $padding);

        return base64_encode($cipher);
    }

    public function test_the_key_is_made_once_and_only_its_public_half_is_shown(): void
    {
        $public = $this->makeKey();
        $this->assertStringContainsString('BEGIN PUBLIC KEY', $public);
        $this->assertSame(4096, openssl_pkey_get_details(openssl_pkey_get_public($public))['bits']);

        $private = DigikalaSetting::current()->private_key;
        $this->assertStringContainsString('PRIVATE KEY', $private);
        // Stored encrypted, not as PEM.
        $this->assertStringNotContainsString('PRIVATE KEY', (string) DB::table('digikala_settings')->value('private_key'));

        $this->actingAs($this->staff, 'web')->get('/admin/digikala')
            ->assertOk()
            ->assertSee('کپی کلید عمومی')
            ->assertSee('BEGIN PUBLIC KEY')
            ->assertDontSee('PRIVATE KEY');

        // A second press would orphan the key Digikala holds.
        $this->actingAs($this->staff, 'web')->post('/admin/digikala/key')->assertSessionHasErrors('key');
        $this->assertSame($public, DigikalaSetting::current()->public_key);
    }

    private function issued(string $access, string $refresh, string $expires = '2030-01-01 00:00:00.000000'): array
    {
        return ['status' => 'ok', 'data' => [
            'access_token' => $access,
            'refresh_token' => $refresh,
            'access_token_expires_at' => ['date' => $expires, 'timezone_type' => 3, 'timezone' => 'Asia/Tehran'],
            'refresh_token_expires_at' => ['date' => '2031-01-01 00:00:00.000000', 'timezone_type' => 3, 'timezone' => 'Asia/Tehran'],
        ]];
    }

    public function test_the_validation_code_is_unlocked_and_traded_for_tokens_whichever_padding(): void
    {
        $public = $this->makeKey();

        $issued = [$this->issued('eyJa.eyJb0.sig', 'refresh-0'), $this->issued('eyJa.eyJb1.sig', 'refresh-1')];
        Http::fake(function ($request) use (&$issued) {
            return str_ends_with($request->url(), '/auth/token')
                ? Http::response(array_shift($issued))
                : Http::response(['status' => 'ok', 'data' => []]);
        });

        foreach ([OPENSSL_PKCS1_OAEP_PADDING, OPENSSL_PKCS1_PADDING] as $i => $padding) {
            $this->actingAs($this->staff, 'web')
                ->post('/admin/digikala/token', ['token' => chunk_split($this->lock("auth-code-{$i}", $public, $padding), 64)])
                ->assertRedirect('/admin/digikala')
                ->assertSessionHasNoErrors();

            Http::assertSent(fn ($r) => str_ends_with($r->url(), '/open-api/v1/auth/token') && $r['authorization_code'] === "auth-code-{$i}");
            $this->assertSame("eyJa.eyJb{$i}.sig", app(Client::class)->token());
            $this->assertSame("refresh-{$i}", DigikalaSetting::current()->refresh_token);
        }

        $this->assertNotSame('refresh-1', DB::table('digikala_settings')->value('refresh_token'));
        $this->assertTrue(app(Client::class)->configured());

        app(Client::class)->get('/open-api/v1/x');
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/open-api/v1/x') && $r->hasHeader('Authorization', 'Bearer eyJa.eyJb1.sig'));

        $this->actingAs($this->staff, 'web')->get('/admin/digikala')
            ->assertSee('به دیجی‌کالا وصل است')
            ->assertSee('/webhooks/digikala')
            ->assertDontSee('eyJa.eyJb1.sig')
            ->assertDontSee('refresh-1');
    }

    public function test_digikala_refusing_the_code_is_said_and_nothing_is_kept(): void
    {
        $public = $this->makeKey();
        Http::fake(['*' => Http::response(['status' => 'error', 'message' => 'authorization code is invalid'], 400)]);

        $this->actingAs($this->staff, 'web')
            ->post('/admin/digikala/token', ['token' => $this->lock('stale', $public, OPENSSL_PKCS1_OAEP_PADDING)])
            ->assertSessionHasErrors('token');

        $this->assertNull(DigikalaSetting::current()->token);
    }

    public function test_a_lapsing_access_token_is_refreshed_and_a_401_is_retried_once(): void
    {
        $public = $this->makeKey();
        $lapsed = now()->subMinute()->setTimezone('Asia/Tehran')->format('Y-m-d H:i:s.u');
        // One closure: every stub of an array fake is evaluated on every
        // request, so two sequences side by side drain each other.
        $refreshes = [$this->issued('eyJnew.eyJx.sig', 'r2'), $this->issued('eyJthird.eyJx.sig', 'r3')];
        $calls = [Http::response(['status' => 'ok', 'data' => []]), Http::response(['status' => 'error'], 401), Http::response(['status' => 'ok', 'data' => ['n' => 1]])];
        Http::fake(function ($request) use ($lapsed, &$refreshes, &$calls) {
            return match (true) {
                str_ends_with($request->url(), '/auth/token') => Http::response($this->issued('eyJold.eyJx.sig', 'r1', $lapsed)),
                str_ends_with($request->url(), '/auth/refresh-token') => Http::response(array_shift($refreshes)),
                default => array_shift($calls),
            };
        });
        $this->actingAs($this->staff, 'web')->post('/admin/digikala/token', ['token' => $this->lock('code', $public, OPENSSL_PKCS1_OAEP_PADDING)]);

        // Lapsed by the clock: refreshed before the call.
        app(Client::class)->get('/open-api/v1/x');
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/auth/refresh-token') && $r['refresh_token'] === 'r1' && $r['access_token'] === 'eyJold.eyJx.sig');
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/open-api/v1/x') && $r->hasHeader('Authorization', 'Bearer eyJnew.eyJx.sig'));
        $this->assertSame('r2', DigikalaSetting::current()->refresh_token);

        // Good by the clock, but Digikala says no: refreshed once, asked again.
        $this->assertSame(['status' => 'ok', 'data' => ['n' => 1]], app(Client::class)->get('/open-api/v1/y'));
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/open-api/v1/y') && $r->hasHeader('Authorization', 'Bearer eyJthird.eyJx.sig'));
        $this->assertSame('r3', DigikalaSetting::current()->refresh_token);
    }

    public function test_a_token_in_the_clear_or_locked_as_json_is_kept_as_it_is(): void
    {
        $public = $this->makeKey();
        Http::fake();

        $this->actingAs($this->staff, 'web')->post('/admin/digikala/token', [
            'token' => $this->lock(json_encode(['access_token' => 'x.y.z', 'refresh_token' => 'r']), $public, OPENSSL_PKCS1_OAEP_PADDING),
        ]);
        $this->assertSame('x.y.z', app(Client::class)->token());

        $this->actingAs($this->staff, 'web')->post('/admin/digikala/token', ['token' => ' eyJh.eyJi.sig ']);
        $this->assertSame('eyJh.eyJi.sig', app(Client::class)->token());
        Http::assertNothingSent();
    }

    public function test_text_the_key_cannot_open_is_refused_and_nothing_is_kept(): void
    {
        $this->makeKey();
        $other = openssl_pkey_get_details(openssl_pkey_new(['private_key_bits' => 2048]))['key'];
        Http::fake();

        $this->actingAs($this->staff, 'web')
            ->post('/admin/digikala/token', ['token' => $this->lock('a.b.c', $other, OPENSSL_PKCS1_OAEP_PADDING)])
            ->assertSessionHasErrors('token');
        $this->actingAs($this->staff, 'web')->post('/admin/digikala/token', ['token' => 'hello'])->assertSessionHasErrors('token');

        $this->assertNull(DigikalaSetting::current()->token);
        $this->assertFalse(app(Client::class)->configured());
        Http::assertNothingSent();
    }

    public function test_the_webhook_answers_at_once_and_starts_no_session(): void
    {
        $this->post('/webhooks/digikala', ['event' => 'anything'])->assertOk()->assertJson(['status' => 'ok'])->assertCookieMissing(config('session.cookie'));
        $this->get('/webhooks/digikala')->assertOk();
    }

    public function test_an_agent_the_gateway_refuses_is_swapped_for_the_next_and_remembered(): void
    {
        config(['services.digikala.token' => 'tok']);
        Cache::forget(Client::AGENT_KEY);
        $first = Client::agents()[0];
        $seen = [];
        Http::fake(function ($request) use ($first, &$seen) {
            $seen[] = $request->header('User-Agent')[0] ?? '';

            return end($seen) === $first
                ? Http::response(['message' => 'Invalid User-Agent!'], 403)
                : Http::response(['status' => 'ok', 'data' => ['items' => [['id' => 7, 'text' => 'کفش ورزشی زنانه', 'leaf' => true]]]]);
        });

        $answer = app(Client::class)->get('/open-api/v1/product-creation/search/category/v2/x');

        $this->assertSame(7, data_get($answer, 'data.items.0.id'));
        $this->assertCount(2, $seen);
        $this->assertNotSame($first, $seen[1]);
        $this->assertSame($seen[1], Cache::get(Client::AGENT_KEY));

        // The next call starts with the one that worked.
        app(Client::class)->get('/open-api/v1/product-creation/search/category/v2/y');
        $this->assertSame($seen[1], $seen[2]);
        $this->assertCount(3, $seen);
    }

    public function test_the_liara_variable_still_wins(): void
    {
        config(['services.digikala.token' => 'from-liara']);
        $this->assertSame('from-liara', app(Client::class)->token());
    }

    public function test_somebody_without_the_catalogue_cannot_make_a_key(): void
    {
        $this->actingAs(User::factory()->create(), 'web')->post('/admin/digikala/key')->assertForbidden();
        $this->assertNull(DigikalaSetting::current()->public_key);
    }
}
