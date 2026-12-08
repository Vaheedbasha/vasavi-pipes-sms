<?php

namespace App\Enums;

enum MovementType: string
{
    case OpeningStock = 'opening_stock';
    case Inward = 'inward';
    case Outward = 'outward';
    case Reversal = 'reversal';

    public function label(): string
    {
        return match ($this) {
            self::OpeningStock => 'Opening Stock',
            self::Inward => 'Inward',
            self::Outward => 'Outward',
            self::Reversal => 'Reversal',
        };
    }
}
