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
}
