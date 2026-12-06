<?php

namespace App\Models;

use App\Concerns\Auditable;
use App\Concerns\GeneratesCode;
use App\Concerns\Recyclable;
use App\Enums\VerificationStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Auth;
use LogicException;

// Status and decision fields change only through App\Services\StockVerificationService.
#[Fillable(['count_date', 'notes'])]
class StockVerification extends Model
{
    use Auditable, GeneratesCode, Recyclable;

    public const CODE_PREFIX = 'SVF';

    protected function casts(): array
    {
        return [
            'status' => VerificationStatus::class,
            'count_date' => 'date',
            'submitted_at' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (StockVerification $verification) {
            $verification->status = VerificationStatus::Draft;
            $verification->created_by = Auth::id();
        });

        static::updating(function (StockVerification $verification) {
            $original = $verification->getOriginal('status');
            $locked = $original instanceof VerificationStatus ? $original !== VerificationStatus::Draft : $original !== 'draft';

            if ($locked && $verification->isDirty(['count_date', 'notes', 'created_by'])) {
                throw new LogicException('A submitted Stock Verification cannot be edited.');
            }
        });

        static::deleting(function (StockVerification $verification) {
            if ($verification->status !== VerificationStatus::Draft) {
                throw new LogicException('Only draft Stock Verifications can be deleted.');
            }
        });
    }

    public function lines(): HasMany
    {
        return $this->hasMany(StockVerificationLine::class);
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
