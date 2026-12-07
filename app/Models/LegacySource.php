<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Stand-in for the source documents of ledger rows posted by the removed Department Returns, Supplier Returns and
 * Stock Verification modules (docs/08, 2026-12-07). The ledger keeps those rows as history, but their documents no
 * longer exist, so `StockMovement::source` resolves to nothing instead of crashing on a missing class.
 */
class LegacySource extends Model
{
    protected $table = 'stock_movements';

    protected static function booted(): void
    {
        static::addGlobalScope('never', fn (Builder $query) => $query->whereRaw('1 = 0'));
    }
}
