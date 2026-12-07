<?php

namespace App\Models;

use App\Enums\VoucherStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

#[Fillable(['item_id', 'quantity', 'line_total'])]
class InwardLine extends Model
{
    protected function casts(): array
    {
        return ['quantity' => 'decimal:2', 'line_total' => 'decimal:2'];
    }

    protected static function booted(): void
    {
        // The UOM is always the item's own fixed UOM, set on the server (never from the browser).
        static::saving(function (InwardLine $line) {
            $line->uom_id = Item::query()->whereKey($line->item_id)->value('uom_id');
        });

        // Lines of a posted voucher are frozen.
        foreach (['creating', 'updating', 'deleting'] as $event) {
            static::$event(function (InwardLine $line) {
                $voucher = $line->inwardTransaction()->first();

                if ($voucher && $voucher->status !== VoucherStatus::Draft) {
                    throw new LogicException('Lines of a posted Inward voucher cannot be changed.');
                }
            });
        }
    }

    public function inwardTransaction(): BelongsTo
    {
        return $this->belongsTo(InwardTransaction::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function uom(): BelongsTo
    {
        return $this->belongsTo(Uom::class);
    }
}
