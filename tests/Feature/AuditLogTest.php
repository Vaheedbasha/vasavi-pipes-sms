<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_entries_are_append_only(): void
    {
        $entry = AuditLogger::record('test.action');

        try {
            $entry->update(['action' => 'tampered']);
            $this->fail('Update should have been blocked.');
        } catch (LogicException) {
            $this->assertSame('test.action', $entry->fresh()->action);
        }

        $this->expectException(LogicException::class);
        $entry->delete();
    }

    public function test_login_and_logout_are_audited(): void
    {
        $user = User::factory()->create();

        event(new Login('web', $user, false));
        event(new Logout('web', $user));

        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.login', 'actor_id' => $user->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.logout', 'actor_id' => $user->id]);
    }

    public function test_role_change_records_before_and_after(): void
    {
        $user = User::factory()->create();

        $user->changeRole(Role::Admin);

        $log = AuditLog::where('action', 'user.role_changed')->firstOrFail();
        $this->assertSame('stores_operator', $log->before['role']);
        $this->assertSame('admin', $log->after['role']);
    }

    public function test_disable_and_enable_are_audited(): void
    {
        $user = User::factory()->create();

        $user->disable();
        $user->enable();

        $this->assertDatabaseHas('audit_logs', ['action' => 'user.disabled', 'subject_id' => $user->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.enabled', 'subject_id' => $user->id]);
    }
}
