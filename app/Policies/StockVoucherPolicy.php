<?php

namespace App\Policies;

use App\Enums\VoucherStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Shared rules for draft/post/reverse stock vouchers: Admin and Operator work; only Admin reverses. */
abstract class StockVoucherPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Model $voucher): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Model $voucher): bool
    {
        return $voucher->status === VoucherStatus::Draft && $this->owns($user, $voucher);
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
        return $voucher->status === VoucherStatus::Draft && $this->owns($user, $voucher);
    }

    public function reverse(User $user, Model $voucher): bool
    {
        return $user->isAdmin() && $voucher->status === VoucherStatus::Posted;
    }

    private function owns(User $user, Model $voucher): bool
    {
        return $user->isAdmin() || $voucher->created_by === $user->getKey();
    }
}
