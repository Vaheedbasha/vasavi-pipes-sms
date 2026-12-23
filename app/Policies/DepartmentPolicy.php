<?php

namespace App\Policies;

use App\Models\Department;
use App\Models\User;

/** C9 (confirmed): Admin manages this master; Operators only select active records in transactions. */
class DepartmentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('departments.view');
    }

    public function view(User $user, Department $department): bool
    {
        return $user->hasPermission('departments.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('departments.create');
    }

    public function update(User $user, Department $department): bool
    {
        return $user->hasPermission('departments.edit');
    }

    public function toggleActive(User $user, Department $department): bool
    {
        return $user->hasPermission('departments.deactivate');
    }

    // Deactivate, never delete: referenced by posted transactions.
    public function delete(User $user, Department $department): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
