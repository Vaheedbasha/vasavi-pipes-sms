<?php

namespace App\Models;

use App\Concerns\Auditable;
use App\Concerns\GeneratesCode;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

#[Fillable(['name'])]
class Machine extends Model
{
    use Auditable, GeneratesCode;

    public const CODE_PREFIX = 'MAC';

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function departments(): BelongsToMany
    {
        return $this->belongsToMany(Department::class);
    }

    public function scopeSelectable(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** Machines that may be chosen on an Outward line for the given Department. */
    public function scopeForDepartment(Builder $query, int|Department $department): Builder
    {
        $id = $department instanceof Department ? $department->getKey() : $department;

        return $query->selectable()->whereHas('departments', fn (Builder $q) => $q->whereKey($id));
    }

    public function isAssociatedWith(int|Department $department): bool
    {
        $id = $department instanceof Department ? $department->getKey() : $department;

        return $this->departments()->whereKey($id)->exists();
    }

    public function setActive(bool $active): void
    {
        $this->forceFill(['is_active' => $active])->save();
    }

    /**
     * Replace the Department associations. A Machine must belong to at least one active Department.
     *
     * @param  array<int, int|string>  $departmentIds
     */
    public function syncDepartments(array $departmentIds): void
    {
        $ids = collect($departmentIds)->map(fn ($id) => (int) $id)->unique()->values();

        if ($ids->isEmpty()) {
            throw new InvalidArgumentException('A machine must be associated with at least one department.');
        }

        $valid = Department::selectable()->whereIn('id', $ids)->pluck('id');
        $current = $this->departments()->pluck('departments.id');

        // Already-linked departments may stay even if later deactivated; new links must be active.
        $allowed = $valid->merge($current->intersect($ids))->unique();

        if ($allowed->count() !== $ids->count()) {
            throw new InvalidArgumentException('Unknown or inactive department selected.');
        }

        $removed = $current->diff($ids);

        if ($removed->isNotEmpty() && DB::table('outward_lines')->where('machine_id', $this->getKey())->whereIn('department_id', $removed)->exists()) {
            throw new InvalidArgumentException('This machine has Outward history for a department you are removing; keep that association.');
        }

        $before = $current->sort()->values()->all();
        $this->departments()->sync($ids->all());
        $after = $ids->sort()->values()->all();

        if ($before !== $after) {
            AuditLogger::record('machine.departments_changed', $this, ['department_ids' => $before], ['department_ids' => $after]);
        }
    }
}
