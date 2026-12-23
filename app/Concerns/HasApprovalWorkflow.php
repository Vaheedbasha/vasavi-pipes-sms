<?php

namespace App\Concerns;

use App\Enums\ApprovalStatus;
use App\Models\User;
use App\Services\Notifier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use LogicException;

/**
 * Operator-submitted / Admin-approved master lifecycle (docs/04 §3) shared by
 * Category, Item and Supplier. Status, ownership and decision fields are never
 * mass assignable; they change only through these methods.
 *
 * Requires columns: status, is_active, created_by, submitted_at, decided_by,
 * decided_at, rejection_reason.
 */
trait HasApprovalWorkflow
{
    public static function bootHasApprovalWorkflow(): void
    {
        static::creating(function ($model) {
            $user = Auth::user();
            $model->created_by = $user?->getKey();

            // Admin-created records are approved directly; Operator-created start as Draft.
            if ($user?->isAdmin()) {
                $model->status = ApprovalStatus::Approved;
                $model->decided_by = $user->getKey();
                $model->decided_at = now();
            } else {
                $model->status = ApprovalStatus::Draft;
            }
        });
    }

    public function initializeHasApprovalWorkflow(): void
    {
        $this->mergeCasts([
            'status' => ApprovalStatus::class,
            'is_active' => 'boolean',
            'submitted_at' => 'datetime',
            'decided_at' => 'datetime',
        ]);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** Approved and active: may be chosen in normal transactions. */
    public function scopeSelectable(Builder $query): Builder
    {
        return $query->where('status', ApprovalStatus::Approved->value)->where('is_active', true);
    }

    /** Admin sees all; Operators see approved records plus their own submissions. */
    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        // Admin, and anyone whose role can approve or edit these records, sees all of them.
        $table = (new static)->getTable();
        if ($user?->isAdmin() || $user?->hasPermission($table.'.approve') || $user?->hasPermission($table.'.edit')) {
            return $query;
        }

        return $query->where(fn (Builder $q) => $q
            ->where('status', ApprovalStatus::Approved->value)
            ->orWhere('created_by', $user?->getKey()));
    }

    public function submit(User $actor): void
    {
        if (! in_array($this->status, [ApprovalStatus::Draft, ApprovalStatus::Rejected], true)) {
            throw new LogicException('Only Draft or Rejected records can be submitted.');
        }

        $this->forceFill([
            'status' => ApprovalStatus::PendingApproval,
            'submitted_at' => now(),
            'rejection_reason' => null,
        ])->save();

        Notifier::admins('Awaiting approval: '.class_basename($this), ($this->name ?? $this->getKey()).' was submitted by '.$actor->name.'.', null, 'inbox-arrow-down', 'warning', [
            'Record type' => class_basename($this),
            'Name' => (string) ($this->name ?? $this->getKey()),
            'Submitted by' => $actor->name,
            'Submitted on' => now()->format('d M Y H:i'),
        ]);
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

        Notifier::user($this->creator, class_basename($this).' approved', (string) ($this->name ?? ''), null, 'check-circle', 'success');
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

        Notifier::user($this->creator, class_basename($this).' rejected', ($this->name ?? '').': '.$reason, null, 'x-circle', 'danger');
    }

    public function setActive(bool $active): void
    {
        $this->forceFill(['is_active' => $active])->save();
    }

    private function ensurePendingAndAdmin(User $actor): void
    {
        if (! $actor->hasPermission($this->getTable().'.approve')) {
            throw new LogicException('Your role cannot approve or reject this kind of record.');
        }

        if ($this->status !== ApprovalStatus::PendingApproval) {
            throw new LogicException('Only a record pending approval can be decided.');
        }
    }
}
