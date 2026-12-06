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

// Status and posting fields change only through App\Services\OpeningStockService.
#[Fillable(['transaction_date', 'notes'])]
class OpeningStock extends Model
{
    use Auditable, GeneratesCode, Recyclable;

    public const CODE_PREFIX = 'OS';

    protected function casts(): array
    {
        return [
            'status' => VoucherStatus::class,
            'transaction_date' => 'date',
            'posted_at' => 'datetime',
            'reversed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (OpeningStock $voucher) {
            $voucher->status = VoucherStatus::Draft;
            $voucher->created_by = Auth::id();
        });

        // Posted/reversed vouchers keep their original values (corrections are reversals).
        static::updating(function (OpeningStock $voucher) {
            $original = $voucher->getOriginal('status');
            $locked = $original instanceof VoucherStatus ? $original !== VoucherStatus::Draft : $original !== 'draft';

            if ($locked && $voucher->isDirty(['transaction_date', 'notes', 'created_by'])) {
                throw new LogicException('A posted Opening Stock voucher cannot be edited.');
            }
        });

        static::deleting(function (OpeningStock $voucher) {
            if ($voucher->status !== VoucherStatus::Draft) {
                throw new LogicException('Only draft Opening Stock vouchers can be deleted.');
            }
        });
    }

    public function lines(): HasMany
    {
        return $this->hasMany(OpeningStockLine::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }
}
