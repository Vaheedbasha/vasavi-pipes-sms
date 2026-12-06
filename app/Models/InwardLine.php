<?php

namespace App\Models;

use App\Enums\SupplierReturnStatus;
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

    /** Quantity still returnable to the supplier: received minus what pending/approved/posted returns already hold. */
    public function returnableQuantity(?int $excludeReturnId = null): string
    {
        $held = SupplierReturnLine::query()
            ->where('inward_line_id', $this->getKey())
            ->whereHas('supplierReturn', fn ($q) => $q
                ->whereIn('status', SupplierReturnStatus::holdingQuantity())
                ->when($excludeReturnId, fn ($q) => $q->where('id', '!=', $excludeReturnId)))
            ->sum('quantity');

        return bcsub((string) $this->quantity, bcadd((string) $held, '0', 2), 2);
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
