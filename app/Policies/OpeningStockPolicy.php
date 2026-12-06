<?php

namespace App\Policies;

use App\Enums\VoucherStatus;
use App\Models\OpeningStock;
use App\Models\User;

/** Admin and Stores Operator may enter Opening Stock; only Admin may reverse a posted voucher. */
class OpeningStockPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, OpeningStock $voucher): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, OpeningStock $voucher): bool
    {
        return $voucher->status === VoucherStatus::Draft && $this->owns($user, $voucher);
    }

    public function delete(User $user, OpeningStock $voucher): bool
    {
        return $this->update($user, $voucher);
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function post(User $user, OpeningStock $voucher): bool
    {
        return $voucher->status === VoucherStatus::Draft && $this->owns($user, $voucher);
    }

    public function reverse(User $user, OpeningStock $voucher): bool
    {
        return $user->isAdmin() && $voucher->status === VoucherStatus::Posted;
    }

    private function owns(User $user, OpeningStock $voucher): bool
    {
        return $user->isAdmin() || $voucher->created_by === $user->getKey();
    }
}
