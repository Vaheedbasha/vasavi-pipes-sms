<?php

namespace App\Models;

use App\Enums\SupplierReturnStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

// unit_cost / return_value are written only by SupplierReturnService at posting (Admin-only data).
#[Fillable(['inward_line_id', 'quantity'])]
class SupplierReturnLine extends Model
{
    protected function casts(): array
    {
        return ['quantity' => 'decimal:2', 'unit_cost' => 'decimal:6', 'return_value' => 'decimal:6'];
    }

    protected static function booted(): void
    {
        // Item and UOM come from the original Inward line; the voucher from the return header
        // (the composite foreign key then proves the Inward line belongs to that voucher).
        static::saving(function (SupplierReturnLine $line) {
            $origin = InwardLine::query()->find($line->inward_line_id);

            if (! $origin) {
                throw new LogicException('The original Inward line does not exist.');
            }

            $line->item_id = $origin->item_id;
            $line->uom_id = $origin->uom_id;
            $line->inward_transaction_id = SupplierReturn::query()->whereKey($line->supplier_return_id)->value('inward_transaction_id');
        });

        static::creating(fn (SupplierReturnLine $line) => self::assertDraft($line));
        static::deleting(fn (SupplierReturnLine $line) => self::assertDraft($line));
        static::updating(function (SupplierReturnLine $line) {
            if ($line->isDirty(['inward_line_id', 'quantity'])) {
                self::assertDraft($line);
            }
        });
    }

    private static function assertDraft(SupplierReturnLine $line): void
    {
        $return = $line->supplierReturn()->first();

        if ($return && $return->status !== SupplierReturnStatus::Draft) {
            throw new LogicException('Lines of a submitted Supplier Return cannot be changed.');
        }
    }

    public function supplierReturn(): BelongsTo
    {
        return $this->belongsTo(SupplierReturn::class);
    }

    public function inwardLine(): BelongsTo
    {
        return $this->belongsTo(InwardLine::class);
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
