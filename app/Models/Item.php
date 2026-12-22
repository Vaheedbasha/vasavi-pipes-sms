<?php

namespace App\Models;

use App\Concerns\Auditable;
use App\Concerns\GeneratesCode;
use App\Concerns\HasApprovalWorkflow;
use App\Enums\ValueTag;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

// Current stock and WAC are NOT item fields: they are derived from the ledger (Phase 3).
#[Fillable(['name', 'description', 'photo_path', 'category_id', 'uom_id', 'min_stock', 'value_tag'])]
class Item extends Model
{
    use Auditable, GeneratesCode, HasApprovalWorkflow;

    public const CODE_PREFIX = 'ITM';

    protected function casts(): array
    {
        return ['min_stock' => 'decimal:3', 'value_tag' => ValueTag::class];
    }

    protected static function booted(): void
    {
        static::saving(function (Item $item) {
            $item->name = preg_replace('/\s+/', ' ', trim((string) $item->name));
        });

        // C7 (confirmed): UOM is locked permanently once the item has any stock movement.
        static::updating(function (Item $item) {
            if ($item->isDirty('uom_id') && $item->hasStockMovements()) {
                throw new LogicException('The UOM of an item cannot be changed after it has stock movements.');
            }
        });
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function balance(): HasOne
    {
        return $this->hasOne(ItemBalance::class);
    }

    public function uom(): BelongsTo
    {
        return $this->belongsTo(Uom::class);
    }

    /** True once any ledger movement exists for this item (UOM is then locked permanently, C7). */
    public function hasStockMovements(): bool
    {
        return StockMovement::query()->where('item_id', $this->getKey())->exists();
    }
}
