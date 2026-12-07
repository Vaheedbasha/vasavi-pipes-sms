<?php

namespace App\Models;

use App\Concerns\Auditable;
use App\Concerns\GeneratesCode;
use App\Concerns\Recyclable;
use App\Enums\VoucherStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Auth;
use LogicException;

// Status and posting fields change only through App\Services\InwardService.
#[Fillable(['supplier_id', 'invoice_number', 'invoice_date', 'transaction_date', 'invoice_total', 'notes'])]
class InwardTransaction extends Model
{
    use Auditable, GeneratesCode, Recyclable;

    public const CODE_PREFIX = 'INW';

    protected function casts(): array
    {
        return [
            'status' => VoucherStatus::class,
            'invoice_date' => 'date',
            'transaction_date' => 'date',
            'invoice_total' => 'decimal:2',
            'posted_at' => 'datetime',
            'reversed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (InwardTransaction $voucher) {
            $voucher->status = VoucherStatus::Draft;
            $voucher->created_by = Auth::id();
        });

        static::saving(function (InwardTransaction $voucher) {
            $voucher->invoice_number = trim((string) $voucher->invoice_number);
        });

        // Posted/reversed vouchers keep their original values (corrections are reversals).
        static::updating(function (InwardTransaction $voucher) {
            $original = $voucher->getOriginal('status');
            $locked = $original instanceof VoucherStatus ? $original !== VoucherStatus::Draft : $original !== 'draft';

            if ($locked && $voucher->isDirty(['supplier_id', 'invoice_number', 'invoice_date', 'transaction_date', 'invoice_total', 'notes', 'created_by'])) {
                throw new LogicException('A posted Inward voucher cannot be edited.');
            }
        });

        static::deleting(function (InwardTransaction $voucher) {
            if ($voucher->status !== VoucherStatus::Draft) {
                throw new LogicException('Only draft Inward vouchers can be deleted.');
            }
        });
    }

    public function lines(): HasMany
    {
        return $this->hasMany(InwardLine::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Sum of the line totals as a 2 dp string (computed, never trusted from the browser). */
    public function linesTotal(): string
    {
        return bcadd((string) $this->lines()->sum('line_total'), '0', 2);
    }
}
