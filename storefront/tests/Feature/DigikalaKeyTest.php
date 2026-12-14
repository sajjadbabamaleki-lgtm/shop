<?php

namespace Tests\Feature;

use App\Models\DigikalaSetting;
use App\Models\Role;
use App\Models\User;
use App\Support\Digikala\Client;
use Database\Seeders\BranchSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    public function test_a_token_locked_to_the_key_is_unlocked_kept_and_used_whichever_padding(): void
    {
        $public = $this->makeKey();

        foreach ([OPENSSL_PKCS1_OAEP_PADDING, OPENSSL_PKCS1_PADDING] as $i => $padding) {
            $token = "aaa.bbb{$i}.ccc";
            $this->actingAs($this->staff, 'web')
                ->post('/admin/digikala/token', ['token' => chunk_split($this->lock($token, $public, $padding), 64)])
                ->assertRedirect('/admin/digikala');
            $this->assertSame($token, app(Client::class)->token());
        }

        $this->assertNotSame('aaa.bbb1.ccc', DB::table('digikala_settings')->value('token'));
        $this->assertTrue(app(Client::class)->configured());

        Http::fake(['*' => Http::response(['status' => 'ok', 'data' => []])]);
        app(Client::class)->get('/open-api/v1/x');
        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer aaa.bbb1.ccc'));

        $this->actingAs($this->staff, 'web')->get('/admin/digikala')
            ->assertSee('به دیجی‌کالا وصل است')
            ->assertDontSee('aaa.bbb1.ccc');
    }

    public function test_json_inside_the_lock_and_a_token_in_the_clear_are_both_taken(): void
    {
        $public = $this->makeKey();

        $this->actingAs($this->staff, 'web')->post('/admin/digikala/token', [
            'token' => $this->lock(json_encode(['access_token' => 'x.y.z', 'refresh_token' => 'r']), $public, OPENSSL_PKCS1_OAEP_PADDING),
        ]);
        $this->assertSame('x.y.z', app(Client::class)->token());

        $this->actingAs($this->staff, 'web')->post('/admin/digikala/token', ['token' => ' eyJh.eyJi.sig ']);
        $this->assertSame('eyJh.eyJi.sig', app(Client::class)->token());
    }

    public function test_text_the_key_cannot_open_is_refused_and_nothing_is_kept(): void
    {
        $this->makeKey();
        $other = openssl_pkey_get_details(openssl_pkey_new(['private_key_bits' => 2048]))['key'];

        $this->actingAs($this->staff, 'web')
            ->post('/admin/digikala/token', ['token' => $this->lock('a.b.c', $other, OPENSSL_PKCS1_OAEP_PADDING)])
            ->assertSessionHasErrors('token');
        $this->actingAs($this->staff, 'web')->post('/admin/digikala/token', ['token' => 'hello'])->assertSessionHasErrors('token');

        $this->assertNull(DigikalaSetting::current()->token);
        $this->assertFalse(app(Client::class)->configured());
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
