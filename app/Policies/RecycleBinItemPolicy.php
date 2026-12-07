<?php

namespace App\Policies;

use App\Models\RecycleBinItem;
use App\Models\User;

/** Recycle Bin is Admin-only. Restore/permanent delete additionally re-check the role in the service. */
class RecycleBinItemPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, RecycleBinItem $item): bool
    {
        return $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, RecycleBinItem $item): bool
    {
        return false;
    }

    public function restore(User $user, RecycleBinItem $item): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, RecycleBinItem $item): bool
    {
        return $user->isAdmin();
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
