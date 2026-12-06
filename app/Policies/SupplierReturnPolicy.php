<?php

namespace App\Policies;

use App\Enums\SupplierReturnStatus;
use App\Models\SupplierReturn;
use App\Models\User;

/** Operator/Admin raise and post; only Admin approves, rejects or reverses. */
class SupplierReturnPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, SupplierReturn $return): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, SupplierReturn $return): bool
    {
        return $return->status === SupplierReturnStatus::Draft && $this->owns($user, $return);
    }

    public function delete(User $user, SupplierReturn $return): bool
    {
        return $this->update($user, $return);
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function submit(User $user, SupplierReturn $return): bool
    {
        return $this->update($user, $return);
    }

    public function approve(User $user, SupplierReturn $return): bool
    {
        return $user->isAdmin() && $return->status === SupplierReturnStatus::PendingApproval;
    }

    public function reject(User $user, SupplierReturn $return): bool
    {
        return $this->approve($user, $return);
    }

    /** The separate dispatch posting: any Stores Operator or Admin, only once approved. */
    public function post(User $user, SupplierReturn $return): bool
    {
        return $return->status === SupplierReturnStatus::Approved;
    }

    public function reverse(User $user, SupplierReturn $return): bool
    {
        return $user->isAdmin() && $return->status === SupplierReturnStatus::Posted;
    }

    private function owns(User $user, SupplierReturn $return): bool
    {
        return $user->isAdmin() || $return->created_by === $user->getKey();
    }
}
