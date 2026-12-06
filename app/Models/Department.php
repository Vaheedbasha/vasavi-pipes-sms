<?php

namespace App\Models;

use App\Concerns\Auditable;
use App\Concerns\GeneratesCode;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

// Minimal master: code + name (docs/02 §1.5). Active flag changes only via setActive().
#[Fillable(['name'])]
class Department extends Model
{
    use Auditable, GeneratesCode;

    public const CODE_PREFIX = 'DEP';

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function machines(): BelongsToMany
    {
        return $this->belongsToMany(Machine::class);
    }

    public function scopeSelectable(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function setActive(bool $active): void
    {
        $this->forceFill(['is_active' => $active])->save();
    }
}
