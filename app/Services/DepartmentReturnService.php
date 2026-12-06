<?php

namespace App\Services;

use App\Enums\MovementType;
use App\Enums\VoucherStatus;
use App\Exceptions\StockException;
use App\Models\DepartmentReturn;
use App\Models\DepartmentReturnLine;
use App\Models\Item;
use App\Models\OutwardLine;
use App\Models\OutwardVoucher;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class DepartmentReturnService
{
    /**
     * Post a draft return atomically. Only ACCEPTED quantity re-enters usable stock, valued at the
     * original Outward unit cost; rejected quantity is recorded but never touches stock.
     */
    public static function post(DepartmentReturn $return, User $actor): DepartmentReturn
    {
        Gate::forUser($actor)->authorize('post', $return);

        return DB::transaction(function () use ($return, $actor) {
            $return = DepartmentReturn::query()->whereKey($return->getKey())->lockForUpdate()->firstOrFail();

            if ($return->status !== VoucherStatus::Draft) {
                throw new StockException('Only a draft return can be posted.');
            }

            // Serialises with other returns and with an Outward reversal on the same voucher.
            $outward = OutwardVoucher::query()->whereKey($return->outward_voucher_id)->lockForUpdate()->firstOrFail();

            if ($outward->status !== VoucherStatus::Posted) {
                throw new StockException('Returns can only be made against a posted Outward voucher.');
            }

            if ($return->transaction_date->isFuture()) {
                throw new StockException('The return date cannot be in the future.');
            }

            if ($return->transaction_date->lt($outward->transaction_date)) {
                throw new StockException('The return date cannot be earlier than the Outward date.');
            }

            if (trim($return->reason) === '' || trim($return->inspection_remarks) === '') {
                throw new StockException('Reason and inspection remarks are required.');
            }

            $lines = $return->lines()->orderBy('item_id')->orderBy('id')->get();

            if ($lines->isEmpty()) {
                throw new StockException('A return needs at least one line.');
            }

            foreach ($lines as $line) {
                self::postLine($return, $outward, $line, $actor);
            }

            $return->forceFill([
                'status' => VoucherStatus::Posted,
                'posted_by' => $actor->getKey(),
                'posted_at' => now(),
            ])->save();

            AuditLogger::record('departmentreturn.posted', $return, ['status' => 'draft'], ['status' => 'posted', 'lines' => $lines->count()], $actor);

            return $return;
        });
    }

    private static function postLine(DepartmentReturn $return, OutwardVoucher $outward, DepartmentReturnLine $line, User $actor): void
    {
        $origin = OutwardLine::query()->whereKey($line->outward_line_id)->lockForUpdate()->firstOrFail();

        if ($origin->outward_voucher_id !== $outward->getKey() || $origin->unit_cost === null) {
            throw new StockException('A return line does not match a posted line of the Outward voucher.');
        }

        $received = (string) $line->received_quantity;
        $accepted = (string) $line->accepted_quantity;
        $rejected = (string) $line->rejected_quantity;

        if (bccomp(bcadd($accepted, $rejected, 2), $received, 2) !== 0) {
            throw new StockException("Accepted + rejected must equal received for {$origin->item->code}.");
        }

        $remaining = $origin->returnableQuantity();

        if (bccomp($received, $remaining, 2) > 0) {
            throw new StockException("Cannot return {$received} of {$origin->item->code}: only {$remaining} is still returnable from the original issue.");
        }

        $unitCost = (string) $origin->unit_cost;
        $value = '0.000000';

        if (bccomp($accepted, '0', 2) > 0) {
            $prior = DepartmentReturnLine::query()
                ->where('outward_line_id', $origin->getKey())
                ->whereHas('departmentReturn', fn ($q) => $q->where('status', VoucherStatus::Posted->value));
            $acceptedBefore = bcadd((string) (clone $prior)->sum('accepted_quantity'), '0', 2);
            $valueBefore = bcadd((string) (clone $prior)->sum('return_value'), '0', 6);

            // The last accepted unit takes whatever value is left, so the sum of returns never
            // drifts from the original issue value through rounding.
            $value = bccomp(bcadd($acceptedBefore, $accepted, 2), (string) $origin->quantity, 2) === 0
                ? bcsub((string) $origin->issue_value, $valueBefore, 6)
                : bcmul($accepted, $unitCost, 6);

            $item = Item::query()->findOrFail($line->item_id);

            $movement = StockLedger::receive(
                $item,
                MovementType::DepartmentReturn,
                $return,
                $return->transaction_date->toDateString(),
                $accepted,
                $value,
                $actor,
            );

            $line->stock_movement_id = $movement->getKey();
        }

        // Return is still a draft here, so the snapshot may be written.
        $line->forceFill(['unit_cost' => $unitCost, 'return_value' => $value])->save();
    }

    /**
     * Admin-only correction: removes exactly what each accepted line added to stock. Blocked if a
     * later movement exists for an item (the returned stock may already have been used).
     */
    public static function reverse(DepartmentReturn $return, User $actor, string $reason): DepartmentReturn
    {
        Gate::forUser($actor)->authorize('reverse', $return);

        if (trim($reason) === '') {
            throw new StockException('A reason is mandatory for a reversal.');
        }

        return DB::transaction(function () use ($return, $actor, $reason) {
            $return = DepartmentReturn::query()->whereKey($return->getKey())->lockForUpdate()->firstOrFail();

            if ($return->status !== VoucherStatus::Posted) {
                throw new StockException('Only a posted return can be reversed.');
            }

            $movements = StockMovement::query()
                ->where('source_type', $return->getMorphClass())
                ->where('source_id', $return->getKey())
                ->where('movement_type', MovementType::DepartmentReturn->value)
                ->orderBy('id')
                ->get();

            $items = Item::query()->whereIn('id', $movements->pluck('item_id')->unique())->orderBy('id')->get()->keyBy('id');
            foreach ($items as $item) {
                StockLedger::lock($item);
            }

            foreach ($movements->groupBy('item_id') as $itemId => $own) {
                if (StockMovement::query()->where('item_id', $itemId)->where('id', '>', $own->max('id'))->exists()) {
                    $item = $items[$itemId];
                    throw new StockException("{$item->code} {$item->name} has later stock movements; the returned stock may already be used, so correct it with a stock adjustment instead.");
                }
            }

            foreach ($movements->sortByDesc('id') as $movement) {
                StockLedger::issue(
                    $items[$movement->item_id],
                    MovementType::Reversal,
                    $return,
                    now()->toDateString(),
                    (string) $movement->quantity_in,
                    $actor,
                    $reason,
                    $movement->id,
                    (string) $movement->value_change,
                );
            }

            $return->forceFill([
                'status' => VoucherStatus::Reversed,
                'reversed_by' => $actor->getKey(),
                'reversed_at' => now(),
                'reversal_reason' => $reason,
            ])->save();

            AuditLogger::record('departmentreturn.reversed', $return, ['status' => 'posted'], ['status' => 'reversed', 'reason' => $reason], $actor);

            return $return;
        });
    }
}
