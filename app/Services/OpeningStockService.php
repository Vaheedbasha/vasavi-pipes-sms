<?php

namespace App\Services;

use App\Enums\MovementType;
use App\Enums\VoucherStatus;
use App\Exceptions\StockException;
use App\Models\Item;
use App\Models\OpeningStock;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class OpeningStockService
{
    /** Post a draft voucher atomically: every line is ledgered or none is. */
    public static function post(OpeningStock $voucher, User $actor): OpeningStock
    {
        Gate::forUser($actor)->authorize('post', $voucher);

        return DB::transaction(function () use ($voucher, $actor) {
            $voucher = OpeningStock::query()->whereKey($voucher->getKey())->lockForUpdate()->firstOrFail();

            if ($voucher->status !== VoucherStatus::Draft) {
                throw new StockException('Only a draft voucher can be posted.');
            }

            if ($voucher->transaction_date->isFuture()) {
                throw new StockException('The transaction date cannot be in the future.');
            }

            // Consistent lock order (by item id) so concurrent vouchers cannot deadlock.
            $lines = $voucher->lines()->orderBy('item_id')->get();

            if ($lines->isEmpty()) {
                throw new StockException('A voucher needs at least one line.');
            }

            foreach ($lines as $line) {
                $item = Item::query()->find($line->item_id);

                if (! $item || ! Item::selectable()->whereKey($item->getKey())->exists()) {
                    throw new StockException("Item {$line->item_id} is not an approved, active item.");
                }

                // Lock first, then check, so two vouchers cannot both pass the eligibility check.
                StockLedger::lock($item);

                if (self::hasActiveMovements($item)) {
                    throw new StockException("{$item->code} {$item->name} already has stock movements; Opening Stock can only be entered once.");
                }

                $totalValue = (string) $line->total_value;
                $unitCost = bcdiv($totalValue, (string) $line->quantity, 6);

                StockLedger::receive(
                    $item,
                    MovementType::OpeningStock,
                    $voucher,
                    $voucher->transaction_date->toDateString(),
                    (string) $line->quantity,
                    $totalValue,
                    $actor,
                );

                // Lines are still frozen-free (voucher is draft): record the derived unit cost.
                $line->forceFill(['unit_cost' => $unitCost])->save();
            }

            $voucher->forceFill([
                'status' => VoucherStatus::Posted,
                'posted_by' => $actor->getKey(),
                'posted_at' => now(),
            ])->save();

            AuditLogger::record('openingstock.posted', $voucher, ['status' => 'draft'], ['status' => 'posted', 'lines' => $lines->count()], $actor);

            return $voucher;
        });
    }

    /**
     * Admin-only correction: books opposite ledger rows and keeps the original visible.
     * Allowed only while no later movement exists for any of the items (otherwise correct it with a new Inward or Outward entry).
     */
    public static function reverse(OpeningStock $voucher, User $actor, string $reason): OpeningStock
    {
        Gate::forUser($actor)->authorize('reverse', $voucher);

        if (trim($reason) === '') {
            throw new StockException('A reason is mandatory for a reversal.');
        }

        return DB::transaction(function () use ($voucher, $actor, $reason) {
            $voucher = OpeningStock::query()->whereKey($voucher->getKey())->lockForUpdate()->firstOrFail();

            if ($voucher->status !== VoucherStatus::Posted) {
                throw new StockException('Only a posted voucher can be reversed.');
            }

            $movements = StockMovement::query()
                ->where('source_type', $voucher->getMorphClass())
                ->where('source_id', $voucher->getKey())
                ->where('movement_type', MovementType::OpeningStock->value)
                ->orderBy('item_id')
                ->get();

            foreach ($movements as $movement) {
                $item = Item::query()->findOrFail($movement->item_id);
                StockLedger::lock($item);

                $later = StockMovement::query()->where('item_id', $item->getKey())->where('id', '>', $movement->id)->exists();

                if ($later) {
                    throw new StockException("{$item->code} {$item->name} has later stock movements; correct it with a new Inward or Outward entry instead.");
                }

                StockLedger::issue(
                    $item,
                    MovementType::Reversal,
                    $voucher,
                    now()->toDateString(),
                    (string) $movement->quantity_in,
                    $actor,
                    $reason,
                    $movement->id,
                );
            }

            $voucher->forceFill([
                'status' => VoucherStatus::Reversed,
                'reversed_by' => $actor->getKey(),
                'reversed_at' => now(),
                'reversal_reason' => $reason,
            ])->save();

            AuditLogger::record('openingstock.reversed', $voucher, ['status' => 'posted'], ['status' => 'reversed', 'reason' => $reason], $actor);

            return $voucher;
        });
    }

    /** Active = any movement other than opening/reversal pairs (i.e. real stock history exists). */
    public static function hasActiveMovements(Item $item): bool
    {
        $hasOther = StockMovement::query()
            ->where('item_id', $item->getKey())
            ->whereNotIn('movement_type', [MovementType::OpeningStock->value, MovementType::Reversal->value])
            ->exists();

        if ($hasOther) {
            return true;
        }

        // An opening movement that has not been reversed still counts as existing stock.
        return StockMovement::query()
            ->where('item_id', $item->getKey())
            ->where('movement_type', MovementType::OpeningStock->value)
            ->whereNotIn('id', StockMovement::query()->whereNotNull('reverses_movement_id')->select('reverses_movement_id'))
            ->exists();
    }
}
