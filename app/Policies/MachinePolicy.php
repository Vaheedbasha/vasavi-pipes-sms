<?php

namespace App\Policies;

use App\Models\Machine;
use App\Models\User;

/** C9 (confirmed): Admin manages this master; Operators only select active records in transactions. */
class MachinePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, Machine $machine): bool
    {
        return $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, Machine $machine): bool
    {
        return $user->isAdmin();
    }

    public function toggleActive(User $user, Machine $machine): bool
    {
        return $user->isAdmin();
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
