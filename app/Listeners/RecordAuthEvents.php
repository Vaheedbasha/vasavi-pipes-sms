<?php

namespace App\Listeners;

use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;

class RecordAuthEvents
{
    public function handleLogin(Login $event): void
    {
        if ($event->user instanceof User) {
            AuditLogger::record('auth.login', $event->user, actor: $event->user);
        }
    }

    public function handleLogout(Logout $event): void
    {
        if ($event->user instanceof User) {
            AuditLogger::record('auth.logout', $event->user, actor: $event->user);
        }
    }

    public function handleFailed(Failed $event): void
    {
        // Never log the submitted password; record only the attempted email.
        AuditLogger::record(
            'auth.login_failed',
            $event->user instanceof User ? $event->user : null,
            after: ['email' => $event->credentials['email'] ?? null],
        );
    }
}
