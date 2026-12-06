<?php

namespace App\Enums;

/** Posting lifecycle for stock vouchers. Drafts never affect stock. */
enum VoucherStatus: string
{
    case Draft = 'draft';
    case Posted = 'posted';
    case Reversed = 'reversed';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function color(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::Posted => 'success',
            self::Reversed => 'danger',
        };
    }
}
