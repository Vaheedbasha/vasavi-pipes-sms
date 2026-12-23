<?php

namespace App\Policies;

use App\Enums\ApprovalStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Shared rules for Category, Item and Supplier, which are submitted by users without the "approve" permission and
 * approved by users with it. What each action needs comes from the role's permissions for the module (items.view, ...).
 */
abstract class ApprovalMasterPolicy
{
    /** The permission module this policy guards, e.g. "items". */
    abstract protected function module(): string;

    private function can(User $user, string $action): bool
    {
        return $user->hasPermission($this->module().'.'.$action);
    }

    public function viewAny(User $user): bool
    {
        return $this->can($user, 'view'); // Users without "edit" or "approve" see approved records plus their own (resource query).
    }

    public function view(User $user, Model $record): bool
    {
        return $this->can($user, 'view') && (
            $this->managesAll($user)
            || $record->status === ApprovalStatus::Approved
            || $record->created_by === $user->getKey()
        );
    }

    public function create(User $user): bool
    {
        return $this->can($user, 'create');
    }

    public function update(User $user, Model $record): bool
    {
        if ($this->can($user, 'edit')) {
            return true;
        }

        // Without "edit", a user changes only their own Draft/Rejected submissions.
        return $this->can($user, 'create')
            && $record->created_by === $user->getKey()
            && in_array($record->status, [ApprovalStatus::Draft, ApprovalStatus::Rejected], true);
    }

    public function submit(User $user, Model $record): bool
    {
        return $this->can($user, 'create')
            && $record->created_by === $user->getKey()
            && in_array($record->status, [ApprovalStatus::Draft, ApprovalStatus::Rejected], true);
    }

    public function approve(User $user, Model $record): bool
    {
        return $this->can($user, 'approve') && $record->status === ApprovalStatus::PendingApproval;
    }

    public function reject(User $user, Model $record): bool
    {
        return $this->approve($user, $record);
    }

    // Active/inactive only means something once the record is approved; until then the approval decision is the control.
    public function toggleActive(User $user, Model $record): bool
    {
        return $this->can($user, 'deactivate') && $record->status === ApprovalStatus::Approved;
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

    /** Admin and anyone who edits or approves records sees every record, not only approved and their own. */
    private function managesAll(User $user): bool
    {
        return $user->isAdmin() || $this->can($user, 'approve') || $this->can($user, 'edit');
    }
}
