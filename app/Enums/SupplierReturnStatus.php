<?php

namespace App\Enums;

/** Draft -> Pending approval -> Approved (no stock change) -> Posted at dispatch; or Rejected; Posted may be Reversed. */
enum SupplierReturnStatus: string
{
    case Draft = 'draft';
    case PendingApproval = 'pending_approval';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Posted = 'posted';
    case Reversed = 'reversed';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::PendingApproval => 'Pending approval',
            self::Approved => 'Approved – awaiting dispatch',
            self::Rejected => 'Rejected',
            self::Posted => 'Posted (dispatched)',
            self::Reversed => 'Reversed',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::PendingApproval => 'warning',
            self::Approved => 'info',
            self::Rejected, self::Reversed => 'danger',
            self::Posted => 'success',
        };
    }

    /** Statuses whose quantity is held against the original Inward line. */
    public static function holdingQuantity(): array
    {
        return [self::PendingApproval->value, self::Approved->value, self::Posted->value];
    }
}
