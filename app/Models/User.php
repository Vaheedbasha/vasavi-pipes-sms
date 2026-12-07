<?php

namespace App\Models;

use App\Enums\Role;
use App\Services\AuditLogger;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;

// role / is_active are deliberately NOT mass assignable: they change only through
// explicit, authorized, audited code paths.
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'disabled_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updated(function (User $user) {
            if ($user->wasChanged('role')) {
                AuditLogger::record(
                    'user.role_changed',
                    $user,
                    ['role' => $user->getOriginal('role')?->value],
                    ['role' => $user->role->value],
                );
            }

            if ($user->wasChanged('is_active')) {
                AuditLogger::record(
                    $user->is_active ? 'user.enabled' : 'user.disabled',
                    $user,
                    ['is_active' => ! $user->is_active],
                    ['is_active' => $user->is_active],
                );
            }
        });
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_active && $this->role instanceof Role;
    }

    public function isAdmin(): bool
    {
        return $this->role === Role::Admin;
    }

    public function isStoresOperator(): bool
    {
        return $this->role === Role::StoresOperator;
    }

    public function isLastActiveAdmin(): bool
    {
        return $this->isAdmin()
            && $this->is_active
            && ! static::query()->where('role', Role::Admin->value)->where('is_active', true)->whereKeyNot($this->getKey())->exists();
    }

    /** Server-side guard for role/status changes: nobody locks themselves out or removes the last active Admin. */
    public function adminChangeBlockedFor(User $actor): ?string
    {
        if ($this->is($actor)) {
            return 'You cannot change your own role or status.';
        }

        if ($this->isLastActiveAdmin()) {
            return 'The last active Admin cannot be demoted or disabled.';
        }

        return null;
    }

    /** Disable the account and revoke every active session immediately. */
    public function disable(): void
    {
        $this->forceFill(['is_active' => false, 'disabled_at' => now(), 'remember_token' => null])->save();

        DB::table(config('session.table', 'sessions'))->where('user_id', $this->getKey())->delete();
    }

    public function enable(): void
    {
        $this->forceFill(['is_active' => true, 'disabled_at' => null])->save();
    }

    public function changeRole(Role $role): void
    {
        $this->forceFill(['role' => $role])->save();
    }

    /**
     * Admin-issued account while mail (invitations) is not configured: create the user with a random
     * temporary password they must replace at first sign-in. Returns the plain password ONCE; it is never stored or logged.
     *
     * @return array{0: User, 1: string}
     */
    public static function provision(string $name, string $email, Role $role): array
    {
        $plain = static::generateTemporaryPassword();

        $user = new static(['name' => $name, 'email' => $email, 'password' => $plain]);
        $user->forceFill(['role' => $role, 'is_active' => true, 'must_change_password' => true, 'email_verified_at' => now()])->save();

        AuditLogger::record('user.created', $user, after: ['role' => $role->value, 'email' => $email, 'via' => 'admin-issued temporary password']);

        return [$user, $plain];
    }

    /** New temporary password; forces a change at next sign-in and signs the user out everywhere. */
    public function issueTemporaryPassword(): string
    {
        $plain = static::generateTemporaryPassword();

        $this->forceFill(['password' => $plain, 'must_change_password' => true, 'remember_token' => null])->save();
        DB::table(config('session.table', 'sessions'))->where('user_id', $this->getKey())->delete();

        AuditLogger::record('user.password_reset_by_admin', $this, after: ['must_change_password' => true]);

        return $plain;
    }

    /** 14 characters, letters and digits only (no look-alikes), always containing both. */
    public static function generateTemporaryPassword(): string
    {
        $letters = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz';
        $digits = '23456789';
        $pool = $letters.$digits;

        $chars = [$letters[random_int(0, strlen($letters) - 1)], $digits[random_int(0, strlen($digits) - 1)]];
        while (count($chars) < 14) {
            $chars[] = $pool[random_int(0, strlen($pool) - 1)];
        }
        shuffle($chars);

        return implode('', $chars);
    }
}
