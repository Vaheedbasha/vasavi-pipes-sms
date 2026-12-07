<?php

namespace App\Models;

use App\Concerns\Auditable;
use App\Concerns\GeneratesCode;
use App\Concerns\HasApprovalWorkflow;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'description'])]
class Category extends Model
{
    use Auditable, GeneratesCode, HasApprovalWorkflow;

    public const CODE_PREFIX = 'CAT';

    public function items(): HasMany
    {
        return $this->hasMany(Item::class);
    }
}
