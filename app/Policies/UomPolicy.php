<?php

namespace App\Policies;

use App\Models\Uom;
use App\Models\User;

/** UOM Master is Admin-managed. Operators select UOMs on Items but never manage them. */
class UomPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('uoms.view');
    }

    public function view(User $user, Uom $uom): bool
    {
        return $user->hasPermission('uoms.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('uoms.create');
    }

    public function update(User $user, Uom $uom): bool
    {
        return $user->hasPermission('uoms.edit');
    }

    public function toggleActive(User $user, Uom $uom): bool
    {
        return $user->hasPermission('uoms.deactivate');
    }

    // UOMs are deactivated, never deleted (they will be referenced by Items).
    public function delete(User $user, Uom $uom): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
