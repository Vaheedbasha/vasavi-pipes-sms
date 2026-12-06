<?php

namespace Tests\Feature;

use App\Filament\Resources\Users\Pages\ManageUsers;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class AccessControlTest extends TestCase
{
    use RefreshDatabase;

    public function test_root_redirects_to_panel_and_has_no_public_page(): void
    {
        $this->get('/')->assertRedirect('/admin');
    }

    public function test_guest_is_sent_to_login(): void
    {
        $this->get('/admin/users')->assertRedirect('/admin/login');
    }

    public function test_admin_can_open_user_administration(): void
    {
        $this->actingAs(User::factory()->admin()->create())->get('/admin/users')->assertOk();
    }

    public function test_stores_operator_cannot_open_user_administration_by_direct_url(): void
    {
        $this->actingAs(User::factory()->create())->get('/admin/users')->assertForbidden();
    }

    public function test_stores_operator_cannot_run_admin_actions_through_livewire(): void
    {
        $operator = User::factory()->create();
        $target = User::factory()->create();

        $this->actingAs($operator);

        Livewire::test(ManageUsers::class)->assertForbidden();
        $this->assertTrue($target->fresh()->is_active);
    }

    public function test_disabled_account_cannot_use_panel(): void
    {
        $user = User::factory()->admin()->disabled()->create();

        $this->actingAs($user)->get('/admin')->assertForbidden();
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

    public function test_admin_cannot_disable_or_demote_self(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->admin()->create();

        $this->actingAs($admin);

        Livewire::test(ManageUsers::class)->callTableAction('disable', $admin);

        $this->assertTrue($admin->fresh()->is_active);
        $this->assertTrue($admin->fresh()->isAdmin());
    }

    public function test_admin_can_disable_another_user(): void
    {
        $admin = User::factory()->admin()->create();
        $operator = User::factory()->create();

        $this->actingAs($admin);

        Livewire::test(ManageUsers::class)->callTableAction('disable', $operator);

        $this->assertFalse($operator->fresh()->is_active);
    }

    public function test_no_employee_login_or_registration_routes_exist(): void
    {
        $this->get('/admin/register')->assertNotFound();
    }
}
