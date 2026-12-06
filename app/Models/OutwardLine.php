<?php

namespace App\Models;

use App\Enums\VoucherStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

// unit_cost / issue_value are written only by OutwardService at posting (Admin-only data).
#[Fillable(['item_id', 'machine_id', 'quantity'])]
class OutwardLine extends Model
{
    protected function casts(): array
    {
        return ['quantity' => 'decimal:2', 'unit_cost' => 'decimal:6', 'issue_value' => 'decimal:6'];
    }

    protected static function booted(): void
    {
        // UOM comes from the item and Department from the voucher: both set on the server.
        static::saving(function (OutwardLine $line) {
            $line->uom_id = Item::query()->whereKey($line->item_id)->value('uom_id');
            $line->department_id = OutwardVoucher::query()->whereKey($line->outward_voucher_id)->value('department_id');
        });

        foreach (['creating', 'updating', 'deleting'] as $event) {
            static::$event(function (OutwardLine $line) {
                $voucher = $line->outwardVoucher()->first();

                if ($voucher && $voucher->status !== VoucherStatus::Draft) {
                    throw new LogicException('Lines of a posted Outward voucher cannot be changed.');
                }
            });
        }
    }

    public function outwardVoucher(): BelongsTo
    {
        return $this->belongsTo(OutwardVoucher::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function uom(): BelongsTo
    {
        return $this->belongsTo(Uom::class);
    }

    /** Quantity already received back on posted Department Returns (accepted + rejected). */
    public function returnedQuantity(): string
    {
        return bcadd((string) DepartmentReturnLine::query()
            ->where('outward_line_id', $this->getKey())
            ->whereHas('departmentReturn', fn ($q) => $q->where('status', VoucherStatus::Posted->value))
            ->sum('received_quantity'), '0', 2);
    }

    /** What may still be returned against this issue line. */
    public function returnableQuantity(): string
    {
        return bcsub((string) $this->quantity, $this->returnedQuantity(), 2);
    }

    public function machine(): BelongsTo
    {
        return $this->belongsTo(Machine::class);
    }
}
