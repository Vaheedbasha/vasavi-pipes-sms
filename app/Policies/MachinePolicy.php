<?php

namespace App\Policies;

use App\Models\Machine;
use App\Models\User;

/** C9 (confirmed): Admin manages this master; Operators only select active records in transactions. */
class MachinePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('machines.view');
    }

    public function view(User $user, Machine $machine): bool
    {
        return $user->hasPermission('machines.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('machines.create');
    }

    public function update(User $user, Machine $machine): bool
    {
        return $user->hasPermission('machines.edit');
    }

    public function toggleActive(User $user, Machine $machine): bool
    {
        return $user->hasPermission('machines.deactivate');
    }

    // Deactivate, never delete: referenced by posted transactions.
    public function delete(User $user, Machine $machine): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
