<?php

namespace App\Enums;

enum MovementType: string
{
    case OpeningStock = 'opening_stock';
    case Inward = 'inward';
    case Outward = 'outward';
    // Legacy: Returns, Supplier Returns and Stock Verification were removed (docs 08). No screen creates these types any
    // more; they stay so historical ledger rows still read correctly.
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
