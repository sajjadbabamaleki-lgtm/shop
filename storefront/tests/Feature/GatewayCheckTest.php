<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\BranchSeeder;
use Database\Seeders\CatalogueSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * `payment:test` from the panel — «چرا درگاه اسنپ پی نمایش داده نمیشه؟».
 *
 * The owner can ask the gateways from a telephone and read their answer; an
 * administrator cannot, because the output carries the server's outgoing
 * address and the shape of the merchant credentials.
 */
class GatewayCheckTest extends TestCase
{
    use RefreshDatabase;

    private function person(string $role): User
    {
        $this->seed([RolesAndPermissionsSeeder::class, BranchSeeder::class, CatalogueSeeder::class]);

        $user = User::create([
            'name' => 'کارمند',
            'email' => str()->random(8).'@vikyplus.test',
            'password' => 'secret',
        ]);
        $user->roles()->attach(Role::where('slug', $role)->firstOrFail());

        return $user;
    }

    public function test_the_owner_asks_and_reads_the_answer(): void
    {
        $owner = $this->person(Role::OWNER);

        $this->actingAs($owner, 'web')->get('/admin/gateway-check')
            ->assertOk()
            ->assertSee('بررسی درگاه پرداخت');

        // The command's own first line, printed on the page.
        $this->actingAs($owner, 'web')->post('/admin/gateway-check', ['amount' => '۳٬۰۰۰٬۰۰۰'])
            ->assertOk()
            ->assertSee('درگاه فعال');
    }

    public function test_an_administrator_cannot_open_it(): void
    {
        $admin = $this->person(Role::ADMIN);

        $this->actingAs($admin, 'web')->get('/admin/gateway-check')->assertForbidden();
        $this->actingAs($admin, 'web')->post('/admin/gateway-check', ['amount' => '1000'])->assertForbidden();
    }
}
