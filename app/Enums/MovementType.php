<?php

namespace App\Enums;

use Illuminate\Support\Facades\DB;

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

    /** True for the types no screen creates any more (kept only so old ledger rows still read correctly). */
    public function isLegacy(): bool
    {
        return in_array($this, [self::DepartmentReturn, self::SupplierReturn, self::Adjustment], true);
    }

    /**
     * Types offered in a ledger filter: the live ones always, a legacy one only while the ledger still holds rows of it
     * (so history can be found, but the removed modules do not look like current features).
     *
     * @return list<self>
     */
    public static function filterable(): array
    {
        $present = DB::table('stock_movements')->distinct()->pluck('movement_type')->all();

        return array_values(array_filter(self::cases(), fn (self $t) => ! $t->isLegacy() || in_array($t->value, $present, true)));
    }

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
