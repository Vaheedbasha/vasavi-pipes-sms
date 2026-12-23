<?php

namespace Tests\Feature\Admin;

use App\Enums\Role;
use App\Livewire\Admin\Users;
use App\Models\AccessRole;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class UsersPageTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create(['name' => 'Asha Admin', 'email' => 'asha@example.test']);
    }

    public function test_only_admins_can_open_the_page(): void
    {
        $this->get(route('sms.admin.users'))->assertRedirect(route('sms.login'));

        $this->actingAs(User::factory()->create())->get(route('sms.admin.users'))->assertForbidden();

        $this->actingAs($this->admin)->get(route('sms.admin.users'))->assertOk()->assertSee('Create user')->assertSee('Asha Admin');
    }

    public function test_creating_a_user_issues_a_one_time_temporary_password_and_forces_a_change(): void
    {
        $component = Livewire::actingAs($this->admin)->test(Users::class)
            ->call('openCreate')
            ->set('name', 'Ravi Operator')
            ->set('email', 'Ravi@Example.test')
            ->set('role', (string) AccessRole::operator()->id)
            ->call('create')
            ->assertHasNoErrors();

        $user = User::where('email', 'ravi@example.test')->firstOrFail();
        $this->assertSame(Role::StoresOperator, $user->role);
        $this->assertTrue($user->must_change_password);
        $this->assertTrue($user->is_active);

        $password = $component->get('tempPassword');
        $this->assertSame(14, strlen($password));
        $this->assertTrue(Hash::check($password, $user->password));
        $component->assertSee($password);

        // The password is never written to the audit log.
        $this->assertStringNotContainsString($password, json_encode(AuditLog::all()->toArray()));

        $component->call('dismissPassword')->assertSet('tempPassword', null)->assertDontSee($password);
    }

    public function test_create_validates_name_email_uniqueness_and_role(): void
    {
        Livewire::actingAs($this->admin)->test(Users::class)
            ->call('openCreate')
            ->call('create')
            ->assertHasErrors(['name', 'email', 'role'])
            ->set('name', 'Dup')->set('email', 'asha@example.test')->set('role', 'superuser')
            ->call('create')
            ->assertHasErrors(['email', 'role']);

        $this->assertSame(1, User::count());
    }

    public function test_role_can_be_changed_but_not_for_yourself(): void
    {
        $operator = User::factory()->create();

        Livewire::actingAs($this->admin)->test(Users::class)
            ->call('openRole', $operator->id)->set('newRole', (string) AccessRole::admin()->id)->call('saveRole')
            ->assertHasNoErrors()->assertSet('roleOpen', false);
        $this->assertSame(Role::Admin, $operator->fresh()->role);

        // Yourself.
        Livewire::actingAs($this->admin)->test(Users::class)
            ->call('openRole', $this->admin->id)->set('newRole', (string) AccessRole::operator()->id)->call('saveRole')
            ->assertHasErrors('newRole');
        $this->assertSame(Role::Admin, $this->admin->fresh()->role);
    }

    public function test_reset_password_generates_a_new_temporary_password_and_signs_the_user_out(): void
    {
        $operator = User::factory()->create(['must_change_password' => false]);
        DB::table('sessions')->insert(['id' => 's1', 'user_id' => $operator->id, 'ip_address' => '127.0.0.1', 'user_agent' => 'x', 'payload' => '', 'last_activity' => time()]);

        $component = Livewire::actingAs($this->admin)->test(Users::class)->call('resetPassword', $operator->id);

        $operator->refresh();
        $this->assertTrue($operator->must_change_password);
        $this->assertTrue(Hash::check($component->get('tempPassword'), $operator->password));
        $this->assertSame(0, DB::table('sessions')->where('user_id', $operator->id)->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.password_reset_by_admin']);
    }

    public function test_an_admin_cannot_reset_their_own_password_here(): void
    {
        $before = $this->admin->password;

        Livewire::actingAs($this->admin)->test(Users::class)->call('resetPassword', $this->admin->id)->assertSet('tempPassword', null);

        $this->assertSame($before, $this->admin->fresh()->password);
    }

    public function test_disable_revokes_sessions_blocks_sign_in_and_enable_restores_it(): void
    {
        $operator = User::factory()->create();
        DB::table('sessions')->insert(['id' => 's2', 'user_id' => $operator->id, 'ip_address' => '127.0.0.1', 'user_agent' => 'x', 'payload' => '', 'last_activity' => time()]);

        Livewire::actingAs($this->admin)->test(Users::class)->call('disable', $operator->id);
        $this->assertFalse($operator->fresh()->is_active);
        $this->assertSame(0, DB::table('sessions')->where('user_id', $operator->id)->count());

        Livewire::actingAs($this->admin)->test(Users::class)->call('enable', $operator->id);
        $this->assertTrue($operator->fresh()->is_active);
    }

    public function test_an_admin_cannot_disable_themselves_or_the_last_active_admin(): void
    {
        Livewire::actingAs($this->admin)->test(Users::class)->call('disable', $this->admin->id);
        $this->assertTrue($this->admin->fresh()->is_active);

        $second = User::factory()->admin()->create();
        $this->admin->disable(); // now the second Admin is the only active one
        Livewire::actingAs($second)->test(Users::class)->call('disable', $this->admin->id); // already disabled: harmless
        Livewire::actingAs($second)->test(Users::class)->call('disable', $second->id);
        $this->assertTrue($second->fresh()->is_active);
    }

    public function test_search_filter_and_sort(): void
    {
        User::factory()->create(['name' => 'Zed Operator', 'email' => 'zed@example.test']);
        User::factory()->create(['name' => 'Amy Operator', 'email' => 'amy@example.test'])->disable();

        Livewire::actingAs($this->admin)->test(Users::class)
            ->set('search', 'zed')->assertSee('Zed Operator')->assertDontSee('Amy Operator')
            ->set('search', '')->set('filters.status', 'disabled')->assertSee('Amy Operator')->assertDontSee('Zed Operator')
            ->call('clearFilters')->set('filters.role', (string) AccessRole::admin()->id)->assertSee('Asha Admin')->assertDontSee('Zed Operator')
            ->call('clearFilters')->call('sort', 'name')->call('sort', 'name')->assertSeeInOrder(['Zed Operator', 'Asha Admin']);
    }

    public function test_search_treats_wildcards_literally(): void
    {
        Livewire::actingAs($this->admin)->test(Users::class)->set('search', '%')->assertDontSee('Asha Admin')->assertSee('No matches');
    }

    public function test_a_stores_operator_cannot_drive_the_component_actions(): void
    {
        $operator = User::factory()->create();
        $victim = User::factory()->create();

        Livewire::actingAs($operator)->test(Users::class)->assertForbidden();
        $this->assertTrue($victim->fresh()->is_active);
    }
}
