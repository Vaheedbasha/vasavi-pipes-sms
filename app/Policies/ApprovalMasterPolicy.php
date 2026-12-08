<?php

namespace App\Policies;

use App\Enums\ApprovalStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Shared rules for Operator-submitted / Admin-approved masters (Category, Item, Supplier). */
abstract class ApprovalMasterPolicy
{
    public function viewAny(User $user): bool
    {
        return true; // Operators are scoped to approved + own records by the resource query.
    }

    public function view(User $user, Model $record): bool
    {
        return $user->isAdmin()
            || $record->status === ApprovalStatus::Approved
            || $record->created_by === $user->getKey();
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Model $record): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        // Operators may edit only their own Draft/Rejected submissions.
        return $record->created_by === $user->getKey()
            && in_array($record->status, [ApprovalStatus::Draft, ApprovalStatus::Rejected], true);
    }

    public function submit(User $user, Model $record): bool
    {
        return $record->created_by === $user->getKey()
            && in_array($record->status, [ApprovalStatus::Draft, ApprovalStatus::Rejected], true);
    }

    public function approve(User $user, Model $record): bool
    {
        return $user->isAdmin() && $record->status === ApprovalStatus::PendingApproval;
    }

    public function reject(User $user, Model $record): bool
    {
        return $this->approve($user, $record);
    }

    // Active/inactive only means something once the record is approved; until then the approval decision is the control.
    public function toggleActive(User $user, Model $record): bool
    {
        return $user->isAdmin() && $record->status === ApprovalStatus::Approved;
    }

    // Deactivate, never delete: referenced by posted transactions.
    public function delete(User $user, Model $record): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
