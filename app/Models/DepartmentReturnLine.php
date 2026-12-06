<?php

namespace App\Models;

use App\Enums\VoucherStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

// unit_cost / return_value are written only by DepartmentReturnService at posting (Admin-only data).
#[Fillable(['outward_line_id', 'received_quantity', 'accepted_quantity', 'rejected_quantity'])]
class DepartmentReturnLine extends Model
{
    protected function casts(): array
    {
        return [
            'received_quantity' => 'decimal:2',
            'accepted_quantity' => 'decimal:2',
            'rejected_quantity' => 'decimal:2',
            'unit_cost' => 'decimal:6',
            'return_value' => 'decimal:6',
        ];
    }

    protected static function booted(): void
    {
        // Item and UOM always come from the original Outward line, set on the server.
        static::saving(function (DepartmentReturnLine $line) {
            $origin = OutwardLine::query()->find($line->outward_line_id);

            if (! $origin) {
                throw new LogicException('The original Outward line does not exist.');
            }

            $line->item_id = $origin->item_id;
            $line->uom_id = $origin->uom_id;
            // Taken from the return header; the composite foreign key then proves the Outward line belongs to it.
            $line->outward_voucher_id = DepartmentReturn::query()->whereKey($line->department_return_id)->value('outward_voucher_id');
        });

        foreach (['creating', 'updating', 'deleting'] as $event) {
            static::$event(function (DepartmentReturnLine $line) {
                $return = $line->departmentReturn()->first();

                if ($return && $return->status !== VoucherStatus::Draft) {
                    throw new LogicException('Lines of a posted Department Return cannot be changed.');
                }
            });
        }
    }

    public function departmentReturn(): BelongsTo
    {
        return $this->belongsTo(DepartmentReturn::class);
    }

    public function outwardLine(): BelongsTo
    {
        return $this->belongsTo(OutwardLine::class);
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
