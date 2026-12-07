<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Filament\Auth\EditProfile;
use App\Filament\Resources\Users\Pages\ManageUsers;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class UserProvisioningTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_creates_an_operator_who_must_change_the_temporary_password(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        Livewire::test(ManageUsers::class)
            ->callAction('createUser', ['name' => 'Ravi Kumar', 'email' => 'ravi@example.test', 'role' => Role::StoresOperator->value])
            ->assertHasNoActionErrors();

        $user = User::where('email', 'ravi@example.test')->firstOrFail();
        $this->assertSame(Role::StoresOperator, $user->role);
        $this->assertTrue($user->is_active);
        $this->assertTrue($user->must_change_password);
        $this->assertNotNull(AuditLog::where('action', 'user.created')->where('subject_id', $user->id)->first());
    }

    public function test_temporary_password_is_strong_and_never_stored_in_plain_text_or_audit(): void
    {
        [$user, $plain] = User::provision('A B', 'ab@example.test', Role::StoresOperator);

        $this->assertSame(14, strlen($plain));
        $this->assertMatchesRegularExpression('/^(?=.*[A-Za-z])(?=.*\d)[A-Za-z0-9]{14}$/', $plain);
        $this->assertTrue(Hash::check($plain, $user->fresh()->password));
        $this->assertNotSame($plain, $user->fresh()->password);
        $this->assertStringNotContainsString($plain, json_encode(AuditLog::all()->toArray()));
    }

    public function test_email_must_be_unique_and_operator_cannot_create_users(): void
    {
        $admin = User::factory()->admin()->create(['email' => 'taken@example.test']);
        $this->actingAs($admin);

        Livewire::test(ManageUsers::class)
            ->callAction('createUser', ['name' => 'Dup', 'email' => 'taken@example.test', 'role' => Role::Admin->value])
            ->assertHasActionErrors(['email']);

        $this->actingAs(User::factory()->create());
        $this->assertFalse(auth()->user()->can('create', User::class));
        $this->actingAs($admin);
        $this->assertTrue(auth()->user()->can('create', User::class));
    }

    public function test_user_with_temporary_password_is_confined_to_profile_until_changed(): void
    {
        [$user, $plain] = User::provision('New Op', 'newop@example.test', Role::StoresOperator);

        $this->actingAs($user)->get('/admin')->assertRedirect('/admin/profile');
        $this->actingAs($user)->get('/admin/items')->assertRedirect('/admin/profile');
        $this->actingAs($user)->get('/admin/profile')->assertOk()->assertSee('temporary password');

        Livewire::actingAs($user)->test(EditProfile::class)
            ->fillForm(['name' => 'New Op', 'password' => 'a-Strong-pass-77', 'passwordConfirmation' => 'a-Strong-pass-77', 'currentPassword' => $plain])
            ->call('save')
            ->assertHasNoFormErrors();

        $user->refresh();
        $this->assertFalse($user->must_change_password);
        $this->assertTrue(Hash::check('a-Strong-pass-77', $user->password));

        // A fresh sign-in with the new password reaches the dashboard (no longer confined to the profile).
        $this->flushSession();
        $this->actingAs($user)->get('/admin')->assertOk();
    }

    public function test_weak_new_password_is_rejected_on_profile(): void
    {
        [$user, $plain] = User::provision('New Op', 'newop@example.test', Role::StoresOperator);

        Livewire::actingAs($user)->test(EditProfile::class)
            ->fillForm(['name' => 'New Op', 'password' => 'short1', 'passwordConfirmation' => 'short1', 'currentPassword' => $plain])
            ->call('save')
            ->assertHasFormErrors(['password']);

        $this->assertTrue($user->fresh()->must_change_password);
    }

    public function test_admin_reset_issues_new_password_revokes_sessions_and_forces_change(): void
    {
        $admin = User::factory()->admin()->create();
        $operator = User::factory()->create();
        $oldHash = $operator->password;
        DB::table('sessions')->insert(['id' => 'sess1', 'user_id' => $operator->id, 'payload' => 'x', 'last_activity' => time()]);

        $this->actingAs($admin);
        Livewire::test(ManageUsers::class)->callTableAction('resetPassword', $operator)->assertHasNoTableActionErrors();

        $operator->refresh();
        $this->assertNotSame($oldHash, $operator->password);
        $this->assertTrue($operator->must_change_password);
        $this->assertDatabaseMissing('sessions', ['id' => 'sess1']);
        $this->assertNotNull(AuditLog::where('action', 'user.password_reset_by_admin')->first());
    }

    public function test_admin_cannot_reset_their_own_password_from_the_users_list(): void
    {
        $admin = User::factory()->admin()->create();
        $hash = $admin->password;

        $this->actingAs($admin);
        Livewire::test(ManageUsers::class)->callTableAction('resetPassword', $admin);

        $this->assertSame($hash, $admin->fresh()->password);
        $this->assertFalse($admin->fresh()->must_change_password);
    }
}
