<?php

namespace App\Enums;

/** Draft -> Pending Approval -> Posted (approved, adjustment booked) or Rejected. */
enum VerificationStatus: string
{
    case Draft = 'draft';
    case PendingApproval = 'pending_approval';
    case Posted = 'posted';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::PendingApproval => 'Pending approval',
            self::Posted => 'Approved & posted',
            self::Rejected => 'Rejected',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::PendingApproval => 'warning',
            self::Posted => 'success',
            self::Rejected => 'danger',
        };
    }
}
