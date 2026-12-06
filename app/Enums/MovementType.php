<?php

namespace App\Enums;

enum MovementType: string
{
    case OpeningStock = 'opening_stock';
    case Inward = 'inward';
    case Outward = 'outward';
    case DepartmentReturn = 'department_return';
    case SupplierReturn = 'supplier_return';
    case Adjustment = 'adjustment';
    case Reversal = 'reversal';

    public function label(): string
    {
        return match ($this) {
            self::OpeningStock => 'Opening Stock',
            self::Inward => 'Inward',
            self::Outward => 'Outward',
            self::DepartmentReturn => 'Department Return',
            self::SupplierReturn => 'Supplier Return',
            self::Adjustment => 'Stock Adjustment',
            self::Reversal => 'Reversal',
        };
    }
}
