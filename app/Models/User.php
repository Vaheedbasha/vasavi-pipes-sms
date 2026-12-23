<?php

namespace App\Models;

use App\Enums\Role;
use App\Services\AuditLogger;
use App\Support\Permissions;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;

// role / is_active are deliberately NOT mass assignable: they change only through
// explicit, authorized, audited code paths.
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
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
            if ($user->wasChanged(['role', 'access_role_id'])) {
                $names = AccessRole::query()->whereIn('id', array_filter([$user->getOriginal('access_role_id'), $user->access_role_id]))->pluck('name', 'id');
                AuditLogger::record(
                    'user.role_changed',
                    $user,
                    ['role' => $names[$user->getOriginal('access_role_id')] ?? $user->getOriginal('role')?->label()],
                    ['role' => $names[$user->access_role_id] ?? $user->role->label()],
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

    /** Permission keys memoised for this instance; see forgetPermissions(). @var array<string, true>|null */
    private ?array $permissionSet = null;

    public function accessRole(): BelongsTo
    {
        return $this->belongsTo(AccessRole::class, 'access_role_id');
    }

    /** The role whose permissions apply: the assigned one, or the built-in role matching the user's base kind. */
    public function effectiveAccessRole(): AccessRole
    {
        return $this->accessRole ?? ($this->isAdmin() ? AccessRole::admin() : AccessRole::operator());
    }

    public function roleName(): string
    {
        return $this->effectiveAccessRole()->name;
    }

    /** Admin holds every permission; everyone else holds what their role grants. */
    public function hasPermission(string $permission): bool
    {
        if ($this->isAdmin()) {
            return true;
        }

        $this->permissionSet ??= array_fill_keys($this->effectiveAccessRole()->permissionKeys(), true);

        return isset($this->permissionSet[$permission]);
    }

    /** Prices, values and cost reports. */
    public function canSeeMoney(): bool
    {
        return $this->hasPermission(Permissions::MONEY);
    }

    public function forgetPermissions(): void
    {
        $this->permissionSet = null;
        $this->unsetRelation('accessRole');
    }

    /** Give the user a role. An Admin-role user is an Admin; any other role makes them a non-Admin (a custom role can never reach the Admin-only areas). */
    public function assignAccessRole(AccessRole $role): void
    {
        $this->forceFill(['role' => $role->isAdminRole() ? Role::Admin : Role::StoresOperator, 'access_role_id' => $role->getKey()])->save();
        $this->forgetPermissions();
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
        $this->assignAccessRole($role === Role::Admin ? AccessRole::admin() : AccessRole::operator());
    }

    /**
     * Admin-issued account while mail (invitations) is not configured: create the user with a random
     * temporary password they must replace at first sign-in. Returns the plain password ONCE; it is never stored or logged.
     *
     * @return array{0: User, 1: string}
     */
    public static function provision(string $name, string $email, Role|AccessRole $role): array
    {
        $accessRole = $role instanceof AccessRole ? $role : ($role === Role::Admin ? AccessRole::admin() : AccessRole::operator());
        $role = $accessRole->isAdminRole() ? Role::Admin : Role::StoresOperator;
        $plain = static::generateTemporaryPassword();

        $user = new static(['name' => $name, 'email' => $email, 'password' => $plain]);
        $user->forceFill(['role' => $role, 'access_role_id' => $accessRole->getKey(), 'is_active' => true, 'must_change_password' => true, 'email_verified_at' => now()])->save();

        AuditLogger::record('user.created', $user, after: ['role' => $accessRole->name, 'email' => $email, 'via' => 'admin-issued temporary password']);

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
