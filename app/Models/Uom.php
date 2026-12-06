<?php

namespace App\Models;

use App\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Centrally maintained Unit of Measure (Admin-managed). Items select from here; no free text. */
#[Fillable(['name', 'is_active'])]
class Uom extends Model
{
    use Auditable;

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** UOMs that may be chosen on Items and transactions. */
    public function scopeSelectable(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
