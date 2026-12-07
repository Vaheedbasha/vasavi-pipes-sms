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

// Status and posting fields change only through App\Services\OutwardService.
#[Fillable(['department_id', 'transaction_date', 'requested_by', 'notes'])]
class OutwardVoucher extends Model
{
    use Auditable, GeneratesCode, Recyclable;

    public const CODE_PREFIX = 'OUT';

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
        static::creating(function (OutwardVoucher $voucher) {
            $voucher->status = VoucherStatus::Draft;
            $voucher->created_by = Auth::id(); // Issued By is always the signed-in user
        });

        static::saving(function (OutwardVoucher $voucher) {
            $voucher->requested_by = trim((string) $voucher->requested_by);
        });

        static::updating(function (OutwardVoucher $voucher) {
            $original = $voucher->getOriginal('status');
            $locked = $original instanceof VoucherStatus ? $original !== VoucherStatus::Draft : $original !== 'draft';

            if ($locked && $voucher->isDirty(['department_id', 'transaction_date', 'requested_by', 'notes', 'created_by'])) {
                throw new LogicException('A posted Outward voucher cannot be edited.');
            }
        });

        static::deleting(function (OutwardVoucher $voucher) {
            if ($voucher->status !== VoucherStatus::Draft) {
                throw new LogicException('Only draft Outward vouchers can be deleted.');
            }

            // Row cascade bypasses model events, so remove the private files explicitly.
            $voucher->attachments->each->delete();
        });
    }

    public function lines(): HasMany
    {
        return $this->hasMany(OutwardLine::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(OutwardAttachment::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
