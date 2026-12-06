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
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\Auth;
use LogicException;

// Status and posting fields change only through App\Services\DepartmentReturnService.
#[Fillable(['outward_voucher_id', 'transaction_date', 'reason', 'inspection_remarks'])]
class DepartmentReturn extends Model
{
    use Auditable, GeneratesCode, Recyclable;

    public const CODE_PREFIX = 'DRT';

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
        static::creating(function (DepartmentReturn $return) {
            $return->status = VoucherStatus::Draft;
            $return->created_by = Auth::id();
        });

        static::saving(function (DepartmentReturn $return) {
            // Department always follows the original Outward voucher (never the browser).
            $return->department_id = OutwardVoucher::query()->whereKey($return->outward_voucher_id)->value('department_id');
        });

        static::updating(function (DepartmentReturn $return) {
            if ($return->isDirty('outward_voucher_id')) {
                throw new LogicException('The original Outward voucher of a return cannot be changed.');
            }

            $original = $return->getOriginal('status');
            $locked = $original instanceof VoucherStatus ? $original !== VoucherStatus::Draft : $original !== 'draft';

            if ($locked && $return->isDirty(['transaction_date', 'reason', 'inspection_remarks', 'created_by'])) {
                throw new LogicException('A posted Department Return cannot be edited.');
            }
        });

        static::deleting(function (DepartmentReturn $return) {
            if ($return->status !== VoucherStatus::Draft) {
                throw new LogicException('Only draft Department Returns can be deleted.');
            }

            $return->attachments->each->delete();
        });
    }

    public function lines(): HasMany
    {
        return $this->hasMany(DepartmentReturnLine::class);
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(ReturnAttachment::class, 'attachable');
    }

    public function outwardVoucher(): BelongsTo
    {
        return $this->belongsTo(OutwardVoucher::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
