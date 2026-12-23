<?php

namespace App\Policies;

use App\Enums\VoucherStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Shared rules for draft/post/reverse stock vouchers. What a user may do comes from the role's permissions for the
 * module (inward.view, inward.create, inward.post, inward.reverse, ...). Drafts are changed only by their creator.
 */
abstract class StockVoucherPolicy
{
    /** The permission module this policy guards, e.g. "inward". */
    abstract protected function module(): string;

    private function can(User $user, string $action): bool
    {
        return $user->hasPermission($this->module().'.'.$action);
    }

    public function viewAny(User $user): bool
    {
        return $this->can($user, 'view');
    }

    public function view(User $user, Model $voucher): bool
    {
        return $this->can($user, 'view');
    }

    public function create(User $user): bool
    {
        return $this->can($user, 'create');
    }

    public function update(User $user, Model $voucher): bool
    {
        return $voucher->status === VoucherStatus::Draft && $this->can($user, 'create') && $this->owns($user, $voucher);
    }

    public function delete(User $user, Model $voucher): bool
    {
        return $this->update($user, $voucher);
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function post(User $user, Model $voucher): bool
    {
        return $voucher->status === VoucherStatus::Draft && $this->can($user, 'post') && $this->owns($user, $voucher);
    }

    public function reverse(User $user, Model $voucher): bool
    {
        return $this->can($user, 'reverse') && $voucher->status === VoucherStatus::Posted;
    }

    /** Excel / PDF export of the module's list. */
    public function export(User $user): bool
    {
        return $this->can($user, 'export') || $user->isAdmin();
    }

    private function owns(User $user, Model $voucher): bool
    {
        return $user->isAdmin() || $voucher->created_by === $user->getKey();
    }
}
