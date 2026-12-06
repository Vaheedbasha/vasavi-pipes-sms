<?php

namespace App\Models;

use App\Concerns\Auditable;
use App\Enums\ApprovalStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use LogicException;

// Only name/description are mass assignable. Status, ownership and decision fields
// change exclusively through the lifecycle methods below.
#[Fillable(['name', 'description'])]
class Category extends Model
{
    use Auditable;

    protected function casts(): array
    {
        return [
            'status' => ApprovalStatus::class,
            'is_active' => 'boolean',
            'submitted_at' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Category $category) {
            $user = Auth::user();
            $category->created_by = $user?->getKey();

            // Admin-created records are approved directly; Operator-created start as Draft.
            if ($user?->isAdmin()) {
                $category->status = ApprovalStatus::Approved;
                $category->decided_by = $user->getKey();
                $category->decided_at = now();
            } else {
                $category->status = ApprovalStatus::Draft;
            }
        });

        // System-generated code derived from the primary key: unique and race-free.
        static::created(function (Category $category) {
            $category->forceFill(['code' => sprintf('CAT-%04d', $category->getKey())])->saveQuietly();
        });
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** Categories that may be chosen on Items and transactions. */
    public function scopeSelectable(Builder $query): Builder
    {
        return $query->where('status', ApprovalStatus::Approved->value)->where('is_active', true);
    }

    public function submit(User $actor): void
    {
        if (! in_array($this->status, [ApprovalStatus::Draft, ApprovalStatus::Rejected], true)) {
            throw new LogicException('Only Draft or Rejected categories can be submitted.');
        }

        $this->forceFill([
            'status' => ApprovalStatus::PendingApproval,
            'submitted_at' => now(),
            'rejection_reason' => null,
        ])->save();
    }

    public function approve(User $actor): void
    {
        $this->ensurePendingAndAdmin($actor);

        $this->forceFill([
            'status' => ApprovalStatus::Approved,
            'decided_by' => $actor->getKey(),
            'decided_at' => now(),
            'rejection_reason' => null,
        ])->save();
    }

    public function reject(User $actor, string $reason): void
    {
        $this->ensurePendingAndAdmin($actor);

        if (trim($reason) === '') {
            throw new InvalidArgumentException('A rejection reason is mandatory.');
        }

        $this->forceFill([
            'status' => ApprovalStatus::Rejected,
            'decided_by' => $actor->getKey(),
            'decided_at' => now(),
            'rejection_reason' => $reason,
        ])->save();
    }

    public function setActive(bool $active): void
    {
        $this->forceFill(['is_active' => $active])->save();
    }

    private function ensurePendingAndAdmin(User $actor): void
    {
        if (! $actor->isAdmin()) {
            throw new LogicException('Only an Admin can approve or reject.');
        }

        if ($this->status !== ApprovalStatus::PendingApproval) {
            throw new LogicException('Only a category pending approval can be decided.');
        }
    }
}
