<?php

namespace App\Models;

use App\Enums\VerificationStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

// Snapshot / adjustment columns are written only by StockVerificationService.
#[Fillable(['item_id', 'counted_quantity', 'reason'])]
class StockVerificationLine extends Model
{
    protected function casts(): array
    {
        return [
            'counted_quantity' => 'decimal:2',
            'system_quantity' => 'decimal:2',
            'variance' => 'decimal:2',
            'adjustment_value' => 'decimal:6',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (StockVerificationLine $line) {
            $line->uom_id = Item::query()->whereKey($line->item_id)->value('uom_id');
            $line->reason = $line->reason === null ? null : trim($line->reason);
        });

        // Counted figures are frozen once submitted; only the service's result columns may change.
        static::creating(fn (StockVerificationLine $line) => self::assertDraft($line));
        static::deleting(fn (StockVerificationLine $line) => self::assertDraft($line));
        static::updating(function (StockVerificationLine $line) {
            if ($line->isDirty(['item_id', 'counted_quantity', 'reason'])) {
                self::assertDraft($line);
            }
        });
    }

    private static function assertDraft(StockVerificationLine $line): void
    {
        $verification = $line->stockVerification()->first();

        if ($verification && $verification->status !== VerificationStatus::Draft) {
            throw new LogicException('Lines of a submitted Stock Verification cannot be changed.');
        }
    }

    public function stockVerification(): BelongsTo
    {
        return $this->belongsTo(StockVerification::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function uom(): BelongsTo
    {
        return $this->belongsTo(Uom::class);
    }
}
