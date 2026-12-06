<?php

namespace App\Services;

use App\Enums\MovementType;
use App\Enums\VerificationStatus;
use App\Exceptions\StockException;
use App\Filament\Resources\StockVerifications\StockVerificationResource;
use App\Models\Item;
use App\Models\ItemBalance;
use App\Models\StockVerification;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class StockVerificationService
{
    /** Submit a counted draft for approval. Snapshots the system quantity and variance; stock is NOT changed. */
    public static function submit(StockVerification $verification, User $actor): StockVerification
    {
        Gate::forUser($actor)->authorize('submit', $verification);

        return DB::transaction(function () use ($verification, $actor) {
            $verification = StockVerification::query()->whereKey($verification->getKey())->lockForUpdate()->firstOrFail();

            if ($verification->status !== VerificationStatus::Draft) {
                throw new StockException('Only a draft verification can be submitted.');
            }

            if ($verification->count_date->isFuture()) {
                throw new StockException('The count date cannot be in the future.');
            }

            $lines = $verification->lines()->orderBy('item_id')->get();

            if ($lines->isEmpty()) {
                throw new StockException('A verification needs at least one counted item.');
            }

            foreach ($lines as $line) {
                $item = Item::query()->find($line->item_id);

                if (! $item || ! Item::selectable()->whereKey($item->getKey())->exists()) {
                    throw new StockException("Item {$line->item_id} is not an approved, active item.");
                }

                $system = (string) (ItemBalance::query()->whereKey($item->getKey())->value('quantity') ?? '0.00');
                $variance = bcsub((string) $line->counted_quantity, $system, 2);

                if (bccomp($variance, '0', 2) !== 0 && ($line->reason === null || $line->reason === '')) {
                    throw new StockException("A reason is required for {$item->code} {$item->name}: the count differs from the system by {$variance}.");
                }

                $line->forceFill(['system_quantity' => $system, 'variance' => $variance])->save();
            }

            $verification->forceFill([
                'status' => VerificationStatus::PendingApproval,
                'submitted_by' => $actor->getKey(),
                'submitted_at' => now(),
            ])->save();

            AuditLogger::record('stockverification.submitted', $verification, ['status' => 'draft'], ['status' => 'pending_approval', 'lines' => $lines->count()], $actor);
            DB::afterCommit(fn () => Notifier::admins('Stock Verification awaiting approval', "{$verification->code} was submitted by {$actor->name}.", StockVerificationResource::getUrl('index'), 'heroicon-o-clipboard-document-check', 'warning'));

            return $verification;
        });
    }

    /** Admin approval: posts every non-zero variance as an adjustment, atomically, valued per interim policy C11 (current WAC). */
    public static function approve(StockVerification $verification, User $actor): StockVerification
    {
        Gate::forUser($actor)->authorize('approve', $verification);

        return DB::transaction(function () use ($verification, $actor) {
            $verification = StockVerification::query()->whereKey($verification->getKey())->lockForUpdate()->firstOrFail();

            if ($verification->status !== VerificationStatus::PendingApproval) {
                throw new StockException('Only a verification pending approval can be approved.');
            }

            $lines = $verification->lines()->orderBy('item_id')->get();
            $adjusted = 0;

            foreach ($lines as $line) {
                $variance = (string) $line->variance;

                if (bccomp($variance, '0', 2) === 0) {
                    continue;
                }

                $item = Item::query()->findOrFail($line->item_id);
                $reason = 'Stock verification '.$verification->code.': '.$line->reason;

                if (bccomp($variance, '0', 2) > 0) {
                    $balance = StockLedger::lock($item);
                    $movement = StockLedger::receive(
                        $item, MovementType::Adjustment, $verification, now()->toDateString(),
                        $variance, bcmul($variance, (string) $balance->wac, 6), $actor, $reason,
                    );
                } else {
                    $movement = StockLedger::issue(
                        $item, MovementType::Adjustment, $verification, now()->toDateString(),
                        ltrim($variance, '-'), $actor, $reason,
                    );
                }

                $line->forceFill([
                    'stock_movement_id' => $movement->getKey(),
                    'adjustment_value' => $movement->value_change,
                ])->save();
                $adjusted++;
            }

            $verification->forceFill([
                'status' => VerificationStatus::Posted,
                'decided_by' => $actor->getKey(),
                'decided_at' => now(),
            ])->save();

            AuditLogger::record('stockverification.approved', $verification, ['status' => 'pending_approval'], ['status' => 'posted', 'adjusted_lines' => $adjusted], $actor);
            DB::afterCommit(fn () => Notifier::user($verification->creator, 'Stock Verification approved', "{$verification->code} was approved and stock adjusted.", StockVerificationResource::getUrl('index'), 'heroicon-o-check-circle', 'success'));

            return $verification;
        });
    }

    public static function reject(StockVerification $verification, User $actor, string $reason): StockVerification
    {
        Gate::forUser($actor)->authorize('reject', $verification);

        if (trim($reason) === '') {
            throw new StockException('A rejection reason is mandatory.');
        }

        return DB::transaction(function () use ($verification, $actor, $reason) {
            $verification = StockVerification::query()->whereKey($verification->getKey())->lockForUpdate()->firstOrFail();

            if ($verification->status !== VerificationStatus::PendingApproval) {
                throw new StockException('Only a verification pending approval can be rejected.');
            }

            $verification->forceFill([
                'status' => VerificationStatus::Rejected,
                'decided_by' => $actor->getKey(),
                'decided_at' => now(),
                'rejection_reason' => trim($reason),
            ])->save();

            AuditLogger::record('stockverification.rejected', $verification, ['status' => 'pending_approval'], ['status' => 'rejected', 'reason' => $reason], $actor);
            DB::afterCommit(fn () => Notifier::user($verification->creator, 'Stock Verification rejected', "{$verification->code}: {$reason}", StockVerificationResource::getUrl('index'), 'heroicon-o-x-circle', 'danger'));

            return $verification;
        });
    }
}
