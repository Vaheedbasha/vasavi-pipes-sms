<?php

namespace App\Services;

use App\Enums\MovementType;
use App\Enums\SupplierReturnStatus;
use App\Enums\VoucherStatus;
use App\Exceptions\StockException;
use App\Filament\Resources\SupplierReturns\SupplierReturnResource;
use App\Models\InwardLine;
use App\Models\InwardTransaction;
use App\Models\Item;
use App\Models\StockMovement;
use App\Models\SupplierReturn;
use App\Models\SupplierReturnLine;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class SupplierReturnService
{
    /** Draft -> pending Admin approval. Quantity is now held against the original Inward line. Stock is NOT changed. */
    public static function submit(SupplierReturn $return, User $actor): SupplierReturn
    {
        Gate::forUser($actor)->authorize('submit', $return);

        return DB::transaction(function () use ($return, $actor) {
            $return = self::lockReturn($return);

            if ($return->status !== SupplierReturnStatus::Draft) {
                throw new StockException('Only a draft return can be submitted.');
            }

            if (trim($return->reason) === '') {
                throw new StockException('A return reason is required.');
            }

            self::assertEligible($return);

            $return->forceFill(['status' => SupplierReturnStatus::PendingApproval, 'submitted_at' => now()])->save();

            AuditLogger::record('supplierreturn.submitted', $return, ['status' => 'draft'], ['status' => 'pending_approval'], $actor);
            DB::afterCommit(fn () => Notifier::admins('Supplier Return awaiting approval', "{$return->code} was submitted by {$actor->name}.", SupplierReturnResource::getUrl('index'), 'heroicon-o-truck', 'warning'));

            return $return;
        });
    }

    /** Admin approval authorises the return but deliberately does NOT deduct stock. */
    public static function approve(SupplierReturn $return, User $actor): SupplierReturn
    {
        Gate::forUser($actor)->authorize('approve', $return);

        return DB::transaction(function () use ($return, $actor) {
            $return = self::lockReturn($return);

            if ($return->status !== SupplierReturnStatus::PendingApproval) {
                throw new StockException('Only a return pending approval can be approved.');
            }

            self::assertEligible($return);

            $return->forceFill(['status' => SupplierReturnStatus::Approved, 'decided_by' => $actor->getKey(), 'decided_at' => now()])->save();

            AuditLogger::record('supplierreturn.approved', $return, ['status' => 'pending_approval'], ['status' => 'approved'], $actor);
            DB::afterCommit(fn () => Notifier::user($return->creator, 'Supplier Return approved', "{$return->code} was approved. Post it once the goods are dispatched.", SupplierReturnResource::getUrl('index'), 'heroicon-o-check-circle', 'success'));

            return $return;
        });
    }

    public static function reject(SupplierReturn $return, User $actor, string $reason): SupplierReturn
    {
        Gate::forUser($actor)->authorize('reject', $return);

        if (trim($reason) === '') {
            throw new StockException('A rejection reason is mandatory.');
        }

        return DB::transaction(function () use ($return, $actor, $reason) {
            $return = self::lockReturn($return);

            if ($return->status !== SupplierReturnStatus::PendingApproval) {
                throw new StockException('Only a return pending approval can be rejected.');
            }

            $return->forceFill([
                'status' => SupplierReturnStatus::Rejected,
                'decided_by' => $actor->getKey(),
                'decided_at' => now(),
                'rejection_reason' => trim($reason),
            ])->save();

            AuditLogger::record('supplierreturn.rejected', $return, ['status' => 'pending_approval'], ['status' => 'rejected', 'reason' => $reason], $actor);
            DB::afterCommit(fn () => Notifier::user($return->creator, 'Supplier Return rejected', "{$return->code}: {$reason}", SupplierReturnResource::getUrl('index'), 'heroicon-o-x-circle', 'danger'));

            return $return;
        });
    }

    /**
     * The separate Post Return step, done after the material has physically left the factory.
     * Issues stock at the ORIGINAL Inward unit cost; refused if stock is no longer sufficient.
     */
    public static function post(SupplierReturn $return, User $actor, ?string $dispatchDate = null): SupplierReturn
    {
        Gate::forUser($actor)->authorize('post', $return);

        return DB::transaction(function () use ($return, $actor, $dispatchDate) {
            $return = self::lockReturn($return);

            if ($return->status !== SupplierReturnStatus::Approved) {
                throw new StockException('Only an approved return can be posted.');
            }

            $date = CarbonImmutable::parse($dispatchDate ?? now()->toDateString())->startOfDay();

            if ($date->isFuture()) {
                throw new StockException('The dispatch date cannot be in the future.');
            }

            $inward = $return->inwardTransaction()->firstOrFail();

            if ($date->lt($inward->transaction_date)) {
                throw new StockException('The dispatch date cannot be earlier than the Inward date.');
            }

            $lines = self::assertEligible($return);

            foreach ($lines as $line) {
                $origin = $line->inwardLine;
                $unitCost = (string) $origin->unit_cost;

                $posted = SupplierReturnLine::query()
                    ->where('inward_line_id', $origin->getKey())
                    ->whereHas('supplierReturn', fn ($q) => $q->where('status', SupplierReturnStatus::Posted->value));
                $qtyBefore = bcadd((string) (clone $posted)->sum('quantity'), '0', 2);
                $valueBefore = bcadd((string) (clone $posted)->sum('return_value'), '0', 6);

                // The last returned unit takes whatever value is left, so returns never drift from the invoice line.
                $value = bccomp(bcadd($qtyBefore, (string) $line->quantity, 2), (string) $origin->quantity, 2) === 0
                    ? bcsub(bcadd((string) $origin->line_total, '0', 6), $valueBefore, 6)
                    : bcmul((string) $line->quantity, $unitCost, 6);

                $movement = StockLedger::issue(
                    Item::query()->findOrFail($line->item_id),
                    MovementType::SupplierReturn,
                    $return,
                    $date->toDateString(),
                    (string) $line->quantity,
                    $actor,
                    null,
                    null,
                    $value,
                );

                $line->forceFill(['unit_cost' => $unitCost, 'return_value' => $value, 'stock_movement_id' => $movement->getKey()])->save();
            }

            $return->forceFill([
                'status' => SupplierReturnStatus::Posted,
                'dispatch_date' => $date->toDateString(),
                'posted_by' => $actor->getKey(),
                'posted_at' => now(),
            ])->save();

            AuditLogger::record('supplierreturn.posted', $return, ['status' => 'approved'], ['status' => 'posted', 'dispatch_date' => $date->toDateString()], $actor);

            return $return;
        });
    }

    /** Admin-only correction: puts the dispatched quantity back at exactly the value it left at. */
    public static function reverse(SupplierReturn $return, User $actor, string $reason): SupplierReturn
    {
        Gate::forUser($actor)->authorize('reverse', $return);

        if (trim($reason) === '') {
            throw new StockException('A reason is mandatory for a reversal.');
        }

        return DB::transaction(function () use ($return, $actor, $reason) {
            $return = self::lockReturn($return);

            if ($return->status !== SupplierReturnStatus::Posted) {
                throw new StockException('Only a posted return can be reversed.');
            }

            $movements = StockMovement::query()
                ->where('source_type', $return->getMorphClass())
                ->where('source_id', $return->getKey())
                ->where('movement_type', MovementType::SupplierReturn->value)
                ->orderBy('item_id')->orderBy('id')
                ->get();

            foreach ($movements as $movement) {
                StockLedger::receive(
                    Item::query()->findOrFail($movement->item_id),
                    MovementType::Reversal,
                    $return,
                    now()->toDateString(),
                    (string) $movement->quantity_out,
                    bcsub('0', (string) $movement->value_change, 6),
                    $actor,
                    $reason,
                    $movement->id,
                );
            }

            $return->forceFill([
                'status' => SupplierReturnStatus::Reversed,
                'reversed_by' => $actor->getKey(),
                'reversed_at' => now(),
                'reversal_reason' => $reason,
            ])->save();

            AuditLogger::record('supplierreturn.reversed', $return, ['status' => 'posted'], ['status' => 'reversed', 'reason' => $reason], $actor);

            return $return;
        });
    }

    private static function lockReturn(SupplierReturn $return): SupplierReturn
    {
        $locked = SupplierReturn::query()->whereKey($return->getKey())->lockForUpdate()->firstOrFail();

        // Serialises quantity allocation with other returns and with an Inward reversal on the same voucher.
        InwardTransaction::query()->whereKey($locked->inward_transaction_id)->lockForUpdate()->firstOrFail();

        return $locked;
    }

    /**
     * The original Inward must be posted, lines must belong to it, and each quantity must fit in what is
     * still returnable (other pending/approved/posted returns hold theirs). No legacy exception (C4).
     *
     * @return Collection<int, SupplierReturnLine>
     */
    private static function assertEligible(SupplierReturn $return): Collection
    {
        $inward = $return->inwardTransaction()->firstOrFail();

        if ($inward->status !== VoucherStatus::Posted) {
            throw new StockException('A Supplier Return needs a posted Inward voucher as its original.');
        }

        $lines = $return->lines()->with('inwardLine.item')->orderBy('item_id')->orderBy('id')->get();

        if ($lines->isEmpty()) {
            throw new StockException('A return needs at least one line.');
        }

        foreach ($lines as $line) {
            /** @var InwardLine $origin */
            $origin = $line->inwardLine;

            if ($origin->inward_transaction_id !== $inward->getKey() || $origin->unit_cost === null) {
                throw new StockException('A return line does not match a posted line of the original Inward.');
            }

            $returnable = $origin->returnableQuantity($return->getKey());

            if (bccomp((string) $line->quantity, $returnable, 2) > 0) {
                throw new StockException("Cannot return {$line->quantity} of {$origin->item->code}: only {$returnable} of the original receipt is still returnable.");
            }
        }

        return $lines;
    }
}
