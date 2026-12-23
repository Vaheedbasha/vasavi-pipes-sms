<?php

namespace App\Models;

use App\Support\Permissions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * A named set of permissions an Admin assigns to users. Two built-in roles exist: Admin (full access, locked) and
 * Stores Operator (editable, cannot be deleted). Not to be confused with App\Enums\Role, which only says whether a
 * user is an Admin at all.
 */
class AccessRole extends Model
{
    protected $table = 'access_roles';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_system' => 'boolean'];
    }

    public const ADMIN = 'admin';

    public const OPERATOR = 'stores_operator';

    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'access_role_id');
    }

    public function isAdminRole(): bool
    {
        return $this->slug === self::ADMIN;
    }

    /** @return list<string> */
    public function permissionKeys(): array
    {
        if ($this->isAdminRole()) {
            return Permissions::all();
        }

        return DB::table('access_role_permissions')->where('access_role_id', $this->getKey())->pluck('permission')->all();
    }

    /** Replace the role's permissions with exactly these (unknown keys are ignored). @param list<string> $keys */
    public function syncPermissions(array $keys): void
    {
        $keys = array_values(array_unique(array_filter($keys, fn ($k) => Permissions::isValid($k))));

        DB::transaction(function () use ($keys) {
            DB::table('access_role_permissions')->where('access_role_id', $this->getKey())->delete();
            DB::table('access_role_permissions')->insert(array_map(fn ($k) => ['access_role_id' => $this->getKey(), 'permission' => $k], $keys));
        });
    }

    public static function admin(): self
    {
        return static::query()->where('slug', self::ADMIN)->firstOrFail();
    }

    public static function operator(): self
    {
        return static::query()->where('slug', self::OPERATOR)->firstOrFail();
    }
}
