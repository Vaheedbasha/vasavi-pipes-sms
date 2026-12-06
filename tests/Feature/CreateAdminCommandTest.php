<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreateAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_an_active_admin_with_hashed_password_and_audit_entry(): void
    {
        $this->artisan('sms:create-admin', ['--name' => 'First Admin', '--email' => 'admin@example.test'])
            ->expectsQuestion('Password (min 12 characters)', 'Str0ng-Password-99')
            ->assertSuccessful();

        $user = User::where('email', 'admin@example.test')->firstOrFail();
        $this->assertSame(Role::Admin, $user->role);
        $this->assertTrue($user->is_active);
        $this->assertNotSame('Str0ng-Password-99', $user->getRawOriginal('password'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.created', 'subject_id' => $user->id]);
    }

    public function test_rejects_weak_password(): void
    {
        $this->artisan('sms:create-admin', ['--name' => 'A', '--email' => 'a@example.test'])
            ->expectsQuestion('Password (min 12 characters)', 'short')
            ->assertFailed();

        $this->assertDatabaseMissing('users', ['email' => 'a@example.test']);
    }
}
