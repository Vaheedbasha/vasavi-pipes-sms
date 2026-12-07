<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AccessControlTest extends TestCase
{
    use RefreshDatabase;

    public function test_root_and_the_old_admin_panel_addresses_land_on_the_application(): void
    {
        $this->get('/')->assertRedirect('/app');
        $this->get('/admin')->assertRedirect('/app');
        $this->get('/admin/login')->assertRedirect('/app');
        $this->get('/admin/items')->assertRedirect('/app/masters/items');
        $this->get('/admin/outward-vouchers/12/edit')->assertRedirect('/app/stock/outward');
    }

    public function test_guest_is_sent_to_the_sign_in_page(): void
    {
        $this->get('/app')->assertRedirect(route('sms.login'));
        $this->get('/app/admin/users')->assertRedirect(route('sms.login'));
    }

    public function test_no_employee_login_or_registration_routes_exist(): void
    {
        foreach (['/register', '/app/register', '/employee/login', '/password/reset'] as $path) {
            $this->get($path)->assertNotFound();
        }
    }

    public function test_a_disabled_account_with_a_live_session_is_refused(): void
    {
        $user = User::factory()->admin()->disabled()->create();

        $this->actingAs($user)->get(route('sms.home'))->assertForbidden();
    }

    public function test_disabling_a_user_revokes_their_sessions(): void
    {
        $user = User::factory()->create();
        DB::table('sessions')->insert([
            'id' => 'abc123', 'user_id' => $user->id, 'payload' => 'x', 'last_activity' => time(),
        ]);

        $user->disable();

        $this->assertFalse($user->fresh()->is_active);
        $this->assertDatabaseMissing('sessions', ['id' => 'abc123']);
    }

    public function test_role_and_status_are_not_mass_assignable(): void
    {
        $user = User::create([
            'name' => 'X', 'email' => 'x@example.test', 'password' => 'secret-password-123',
            'role' => 'admin', 'is_active' => false,
        ]);

        $this->assertFalse($user->fresh()->isAdmin());
        $this->assertTrue($user->fresh()->is_active);
    }

    public function test_database_rejects_unknown_roles(): void
    {
        $user = User::factory()->create();

        $this->expectException(QueryException::class);
        DB::table('users')->where('id', $user->id)->update(['role' => 'employee']);
    }

    public function test_passwords_are_hashed(): void
    {
        $user = User::factory()->create(['password' => 'plain-text-password-1']);

        $this->assertNotSame('plain-text-password-1', $user->getRawOriginal('password'));
    }
}
