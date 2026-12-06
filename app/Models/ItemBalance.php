<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Current quantity / stock value / WAC of an item. This is a projection of the ledger that is
 * written only by App\Services\StockLedger (under a row lock) and can be re-derived from
 * stock_movements. It is not editable from any screen.
 */
class ItemBalance extends Model
{
    protected $primaryKey = 'item_id';

    public $incrementing = false;

    protected $guarded = [];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }
}
