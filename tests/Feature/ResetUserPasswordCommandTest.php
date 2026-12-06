<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ResetUserPasswordCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_sets_a_new_password_and_can_promote_to_admin_with_audit(): void
    {
        $user = User::factory()->create(['email' => 'owner@example.test']);
        $user->forceFill(['role' => Role::StoresOperator])->save();

        $this->artisan('sms:reset-password', ['email' => 'owner@example.test', '--admin' => true])
            ->expectsQuestion('New password (min 12 characters)', 'Str0ng-Password-99')
            ->assertSuccessful();

        $user->refresh();
        $this->assertTrue(Hash::check('Str0ng-Password-99', $user->password));
        $this->assertSame(Role::Admin, $user->role);
        $this->assertTrue($user->is_active);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.password_reset_cli', 'subject_id' => $user->id]);
    }

    public function test_without_admin_flag_the_role_is_unchanged(): void
    {
        $user = User::factory()->create(['email' => 'op@example.test']);
        $user->forceFill(['role' => Role::StoresOperator])->save();

        $this->artisan('sms:reset-password', ['email' => 'op@example.test'])
            ->expectsQuestion('New password (min 12 characters)', 'Str0ng-Password-99')
            ->assertSuccessful();

        $this->assertSame(Role::StoresOperator, $user->refresh()->role);
    }

    public function test_rejects_weak_password_and_unknown_email(): void
    {
        $user = User::factory()->create(['email' => 'op@example.test']);
        $old = $user->password;

        $this->artisan('sms:reset-password', ['email' => 'op@example.test'])
            ->expectsQuestion('New password (min 12 characters)', 'short')
            ->assertFailed();
        $this->assertSame($old, $user->refresh()->password);

        $this->artisan('sms:reset-password', ['email' => 'nobody@example.test'])->assertFailed();
    }
}
