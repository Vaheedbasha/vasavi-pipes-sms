<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserProvisioningTest extends TestCase
{
    use RefreshDatabase;

    public function test_temporary_password_is_strong_and_never_stored_in_plain_text_or_audit(): void
    {
        [$user, $plain] = User::provision('A B', 'ab@example.test', Role::StoresOperator);

        $this->assertSame(14, strlen($plain));
        $this->assertMatchesRegularExpression('/^(?=.*[A-Za-z])(?=.*\d)[A-Za-z0-9]{14}$/', $plain);
        $this->assertTrue(Hash::check($plain, $user->fresh()->password));
        $this->assertNotSame($plain, $user->fresh()->password);
        $this->assertStringNotContainsString($plain, json_encode(AuditLog::all()->toArray()));
    }
}
