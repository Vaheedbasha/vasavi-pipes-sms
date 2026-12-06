<?php

namespace App\Policies;

use App\Enums\ApprovalStatus;
use App\Models\Category;
use App\Models\User;

class CategoryPolicy
{
    public function viewAny(User $user): bool
    {
        return true; // both roles; Operators are scoped to approved + own records in the resource query
    }

    public function view(User $user, Category $category): bool
    {
        return $user->isAdmin()
            || $category->status === ApprovalStatus::Approved
            || $category->created_by === $user->getKey();
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Category $category): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        // Operators may edit only their own Draft/Rejected submissions.
        return $category->created_by === $user->getKey()
            && in_array($category->status, [ApprovalStatus::Draft, ApprovalStatus::Rejected], true);
    }

    public function submit(User $user, Category $category): bool
    {
        return $category->created_by === $user->getKey()
            && in_array($category->status, [ApprovalStatus::Draft, ApprovalStatus::Rejected], true);
    }

    public function approve(User $user, Category $category): bool
    {
        return $user->isAdmin() && $category->status === ApprovalStatus::PendingApproval;
    }

    public function reject(User $user, Category $category): bool
    {
        return $this->approve($user, $category);
    }

    public function toggleActive(User $user, Category $category): bool
    {
        return $user->isAdmin();
    }

    // Categories are deactivated, never deleted (Items will reference them).
    public function delete(User $user, Category $category): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
