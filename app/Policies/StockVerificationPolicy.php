<?php

namespace App\Policies;

use App\Enums\VerificationStatus;
use App\Models\StockVerification;
use App\Models\User;

/** Admin and Operator may count and submit; only Admin approves or rejects. */
class StockVerificationPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, StockVerification $verification): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, StockVerification $verification): bool
    {
        return $verification->status === VerificationStatus::Draft && $this->owns($user, $verification);
    }

    public function delete(User $user, StockVerification $verification): bool
    {
        return $this->update($user, $verification);
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function submit(User $user, StockVerification $verification): bool
    {
        return $this->update($user, $verification);
    }

    public function approve(User $user, StockVerification $verification): bool
    {
        return $user->isAdmin() && $verification->status === VerificationStatus::PendingApproval;
    }

    public function reject(User $user, StockVerification $verification): bool
    {
        return $this->approve($user, $verification);
    }

    private function owns(User $user, StockVerification $verification): bool
    {
        return $user->isAdmin() || $verification->created_by === $user->getKey();
    }
}
