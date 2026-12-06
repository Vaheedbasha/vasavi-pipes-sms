<?php

namespace App\Services;

use App\Enums\MovementType;
use App\Enums\SupplierReturnStatus;
use App\Enums\VoucherStatus;
use App\Exceptions\StockException;
use App\Models\InwardTransaction;
use App\Models\Item;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SupplierReturn;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class InwardService
{
    /** Post a draft Inward atomically: every line is ledgered (stock + WAC) or none is. */
    public static function post(InwardTransaction $voucher, User $actor): InwardTransaction
    {
        Gate::forUser($actor)->authorize('post', $voucher);

        return DB::transaction(function () use ($voucher, $actor) {
            $voucher = InwardTransaction::query()->whereKey($voucher->getKey())->lockForUpdate()->firstOrFail();

            if ($voucher->status !== VoucherStatus::Draft) {
                throw new StockException('Only a draft voucher can be posted.');
            }

            if ($voucher->transaction_date->isFuture() || $voucher->invoice_date->isFuture()) {
                throw new StockException('Transaction and invoice dates cannot be in the future.');
            }

            if (! Supplier::selectable()->whereKey($voucher->supplier_id)->exists()) {
                throw new StockException('The supplier is not approved and active.');
            }

            if (trim($voucher->invoice_number) === '') {
                throw new StockException('Invoice number is required.');
            }

            // Consistent lock order (item id, then line id) so concurrent vouchers cannot deadlock.
            $lines = $voucher->lines()->orderBy('item_id')->orderBy('id')->get();

            if ($lines->isEmpty()) {
                throw new StockException('A voucher needs at least one line.');
            }

            // C2: when the invoice shows a combined total, the manual line allocation must match it exactly.
            if ($voucher->invoice_total !== null) {
                $sum = bcadd((string) $lines->sum('line_total'), '0', 2);
                $diff = bcsub((string) $voucher->invoice_total, $sum, 2);

                if (bccomp($diff, '0', 2) !== 0) {
                    throw new StockException("Line totals ({$sum}) do not add up to the invoice total ({$voucher->invoice_total}); difference {$diff}.");
                }
            }

            foreach ($lines as $line) {
                $item = Item::query()->find($line->item_id);

                if (! $item || ! Item::selectable()->whereKey($item->getKey())->exists()) {
                    throw new StockException("Item {$line->item_id} is not an approved, active item.");
                }

                if ($item->uom_id !== $line->uom_id) {
                    throw new StockException("The UOM of {$item->code} changed since the draft was saved; re-enter the line.");
                }

                $lineTotal = (string) $line->line_total;

                StockLedger::receive(
                    $item,
                    MovementType::Inward,
                    $voucher,
                    $voucher->transaction_date->toDateString(),
                    (string) $line->quantity,
                    $lineTotal,
                    $actor,
                );

                // Voucher is still a draft here, so recording the derived unit cost is allowed.
                $line->forceFill(['unit_cost' => bcdiv($lineTotal, (string) $line->quantity, 6)])->save();
            }

            $voucher->forceFill([
                'status' => VoucherStatus::Posted,
                'posted_by' => $actor->getKey(),
                'posted_at' => now(),
            ])->save();

            AuditLogger::record('inwardtransaction.posted', $voucher, ['status' => 'draft'], ['status' => 'posted', 'lines' => $lines->count()], $actor);

            return $voucher;
        });
    }

    /**
     * Admin-only correction: removes exactly what each line received (quantity and value) via
     * opposite ledger rows; the original stays visible. Blocked if any later movement exists for
     * an item (then correct with a Supplier Return or stock adjustment instead).
     */
    public static function reverse(InwardTransaction $voucher, User $actor, string $reason): InwardTransaction
    {
        Gate::forUser($actor)->authorize('reverse', $voucher);

        if (trim($reason) === '') {
            throw new StockException('A reason is mandatory for a reversal.');
        }

        return DB::transaction(function () use ($voucher, $actor, $reason) {
            $voucher = InwardTransaction::query()->whereKey($voucher->getKey())->lockForUpdate()->firstOrFail();

            if ($voucher->status !== VoucherStatus::Posted) {
                throw new StockException('Only a posted voucher can be reversed.');
            }

            if (SupplierReturn::query()->where('inward_transaction_id', $voucher->getKey())->whereIn('status', SupplierReturnStatus::holdingQuantity())->exists()) {
                throw new StockException('This voucher has pending, approved or posted Supplier Returns; reverse or reject those first.');
            }

            $movements = StockMovement::query()
                ->where('source_type', $voucher->getMorphClass())
                ->where('source_id', $voucher->getKey())
                ->where('movement_type', MovementType::Inward->value)
                ->orderBy('id')
                ->get();

            // Lock every affected item first (by id), then verify nothing happened after this voucher.
            $items = Item::query()->whereIn('id', $movements->pluck('item_id')->unique())->orderBy('id')->get()->keyBy('id');
            foreach ($items as $item) {
                StockLedger::lock($item);
            }

            foreach ($movements->groupBy('item_id') as $itemId => $own) {
                $later = StockMovement::query()->where('item_id', $itemId)->where('id', '>', $own->max('id'))->exists();

                if ($later) {
                    $item = $items[$itemId];
                    throw new StockException("{$item->code} {$item->name} has later stock movements; correct it with a Supplier Return or stock adjustment instead.");
                }
            }

            // Newest first, so each reversal runs against exactly the state its receipt created.
            foreach ($movements->sortByDesc('id') as $movement) {
                StockLedger::issue(
                    $items[$movement->item_id],
                    MovementType::Reversal,
                    $voucher,
                    now()->toDateString(),
                    (string) $movement->quantity_in,
                    $actor,
                    $reason,
                    $movement->id,
                    (string) $movement->value_change,
                );
            }

            $voucher->forceFill([
                'status' => VoucherStatus::Reversed,
                'reversed_by' => $actor->getKey(),
                'reversed_at' => now(),
                'reversal_reason' => $reason,
            ])->save();

            AuditLogger::record('inwardtransaction.reversed', $voucher, ['status' => 'posted'], ['status' => 'reversed', 'reason' => $reason], $actor);

            return $voucher;
        });
    }
}
