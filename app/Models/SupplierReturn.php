<?php

namespace App\Models;

use App\Concerns\Auditable;
use App\Concerns\GeneratesCode;
use App\Concerns\Recyclable;
use App\Enums\SupplierReturnStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\Auth;
use LogicException;

// Status, decision and posting fields change only through App\Services\SupplierReturnService.
#[Fillable(['inward_transaction_id', 'reason', 'credit_note_reference', 'notes'])]
class SupplierReturn extends Model
{
    use Auditable, GeneratesCode, Recyclable;

    public const CODE_PREFIX = 'SRT';

    protected function casts(): array
    {
        return [
            'status' => SupplierReturnStatus::class,
            'submitted_at' => 'datetime',
            'decided_at' => 'datetime',
            'dispatch_date' => 'date',
            'posted_at' => 'datetime',
            'reversed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (SupplierReturn $return) {
            $return->status = SupplierReturnStatus::Draft;
            $return->created_by = Auth::id();
        });

        static::saving(function (SupplierReturn $return) {
            // Supplier always follows the original Inward voucher (never the browser).
            $return->supplier_id = InwardTransaction::query()->whereKey($return->inward_transaction_id)->value('supplier_id');
        });

        static::updating(function (SupplierReturn $return) {
            if ($return->isDirty('inward_transaction_id')) {
                throw new LogicException('The original Inward voucher of a return cannot be changed.');
            }

            $original = $return->getOriginal('status');
            $locked = $original instanceof SupplierReturnStatus ? $original !== SupplierReturnStatus::Draft : $original !== 'draft';

            if ($locked && $return->isDirty(['reason', 'credit_note_reference', 'notes', 'created_by'])) {
                throw new LogicException('A submitted Supplier Return cannot be edited.');
            }
        });

        static::deleting(function (SupplierReturn $return) {
            if ($return->status !== SupplierReturnStatus::Draft) {
                throw new LogicException('Only draft Supplier Returns can be deleted.');
            }

            $return->attachments->each->delete();
        });
    }

    public function lines(): HasMany
    {
        return $this->hasMany(SupplierReturnLine::class);
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(ReturnAttachment::class, 'attachable');
    }

    public function inwardTransaction(): BelongsTo
    {
        return $this->belongsTo(InwardTransaction::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
