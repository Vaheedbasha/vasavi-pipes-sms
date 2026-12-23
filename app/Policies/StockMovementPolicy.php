<?php

namespace App\Policies;

use App\Models\StockMovement;
use App\Models\User;

/** The ledger is read-only for everyone; it is written only by the posting service. */
class StockMovementPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('ledger.view');
    }

    public function view(User $user, StockMovement $movement): bool
    {
        return $user->hasPermission('ledger.view');
    }

    public function export(User $user): bool
    {
        return $user->hasPermission('ledger.export');
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, StockMovement $movement): bool
    {
        return false;
    }

    public function delete(User $user, StockMovement $movement): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
