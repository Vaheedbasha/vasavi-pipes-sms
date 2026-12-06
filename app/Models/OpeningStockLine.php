<?php

namespace App\Models;

use App\Enums\VoucherStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

#[Fillable(['item_id', 'quantity', 'total_value'])]
class OpeningStockLine extends Model
{
    protected function casts(): array
    {
        return ['quantity' => 'decimal:2', 'total_value' => 'decimal:2'];
    }

    protected static function booted(): void
    {
        // Lines of a posted voucher are frozen.
        foreach (['creating', 'updating', 'deleting'] as $event) {
            static::$event(function (OpeningStockLine $line) {
                $voucher = $line->openingStock()->first();

                if ($voucher && $voucher->status !== VoucherStatus::Draft) {
                    throw new LogicException('Lines of a posted Opening Stock voucher cannot be changed.');
                }
            });
        }
    }

    public function openingStock(): BelongsTo
    {
        return $this->belongsTo(OpeningStock::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }
}
