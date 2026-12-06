<?php

namespace App\Services;

use App\Enums\MovementType;
use App\Exceptions\StockException;
use App\Models\Item;
use App\Models\ItemBalance;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * The only writer of stock_movements / item_balances.
 *
 * Quantities: 2 dp. Money: 2 dp at the edges; unit cost, WAC and running stock value use
 * 6 dp internally (owner-confirmed precision policy). All arithmetic uses bcmath strings,
 * never floats. Callers wrap multi-line vouchers in one DB transaction; record() refuses to
 * run outside a transaction and locks the item balance row so concurrent postings serialize.
 */
class StockLedger
{
    private const QTY = 2;

    private const COST = 6;

    /** Receive stock: adds quantity and `$totalValue`, recomputing WAC. */
    public static function receive(
        Item $item,
        MovementType $type,
        Model $source,
        string $transactionDate,
        string $quantity,
        string $totalValue,
        User $actor,
        ?string $reason = null,
        ?int $reversesMovementId = null,
    ): StockMovement {
        self::assertInTransaction();
        self::assertPositive($quantity);

        if (bccomp($totalValue, '0', self::COST) < 0) {
            throw new StockException('Stock value cannot be negative.');
        }

        $balance = self::lock($item);

        $newQty = bcadd($balance->quantity, $quantity, self::QTY);
        $newValue = bcadd($balance->stock_value, $totalValue, self::COST);
        $unitCost = bcdiv($totalValue, $quantity, self::COST);

        return self::write($balance, $item, $type, $source, $transactionDate, $quantity, '0', $newQty, $unitCost,
            $totalValue, $newValue, $actor, $reason, $reversesMovementId);
    }

    /** Issue stock at the current WAC. Fails (nothing written) if it would make stock negative. */
    public static function issue(
        Item $item,
        MovementType $type,
        Model $source,
        string $transactionDate,
        string $quantity,
        User $actor,
        ?string $reason = null,
        ?int $reversesMovementId = null,
        ?string $exactValue = null,
    ): StockMovement {
        self::assertInTransaction();
        self::assertPositive($quantity);

        $balance = self::lock($item);

        if (bccomp($quantity, $balance->quantity, self::QTY) > 0) {
            throw new StockException("Insufficient stock for {$item->code} {$item->name}: available {$balance->quantity}, requested {$quantity}.");
        }

        $newQty = bcsub($balance->quantity, $quantity, self::QTY);

        if ($exactValue !== null) {
            // Reversal of a specific receipt: remove exactly the value that receipt added.
            $valueOut = $exactValue;
            $unitCost = bcdiv($exactValue, $quantity, self::COST);
        } else {
            $unitCost = $balance->wac;
            // Issuing everything clears the value exactly, so no rounding residue is left behind.
            $valueOut = bccomp($newQty, '0', self::QTY) === 0
                ? $balance->stock_value
                : bcmul($quantity, $unitCost, self::COST);
        }

        $newValue = bcsub($balance->stock_value, $valueOut, self::COST);

        if (bccomp($newValue, '0', self::COST) < 0 || (bccomp($newQty, '0', self::QTY) === 0 && bccomp($newValue, '0', self::COST) !== 0)) {
            throw new StockException('Stock value would become inconsistent for '.$item->code.'; posting refused.');
        }

        return self::write($balance, $item, $type, $source, $transactionDate, '0', $quantity, $newQty, $unitCost,
            bcsub('0', $valueOut, self::COST), $newValue, $actor, $reason, $reversesMovementId);
    }

    /** Fresh, locked balance row for an item (created at zero on first use). */
    public static function lock(Item $item): ItemBalance
    {
        ItemBalance::query()->insertOrIgnore([
            'item_id' => $item->getKey(),
            'quantity' => 0,
            'stock_value' => 0,
            'wac' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return ItemBalance::query()->whereKey($item->getKey())->lockForUpdate()->firstOrFail();
    }

    private static function write(
        ItemBalance $balance,
        Item $item,
        MovementType $type,
        Model $source,
        string $date,
        string $in,
        string $out,
        string $newQty,
        string $unitCost,
        string $valueChange,
        string $newValue,
        User $actor,
        ?string $reason,
        ?int $reversesId,
    ): StockMovement {
        $movement = StockMovement::create([
            'item_id' => $item->getKey(),
            'movement_type' => $type,
            'source_type' => $source->getMorphClass(),
            'source_id' => $source->getKey(),
            'transaction_date' => $date,
            'entered_at' => now(),
            'quantity_in' => $in,
            'quantity_out' => $out,
            'balance_after' => $newQty,
            'unit_cost' => $unitCost,
            'value_change' => $valueChange,
            'value_after' => $newValue,
            'created_by' => $actor->getKey(),
            'reverses_movement_id' => $reversesId,
            'reason' => $reason,
        ]);

        $wac = bccomp($newQty, '0', self::QTY) > 0 ? bcdiv($newValue, $newQty, self::COST) : '0';

        $balance->forceFill([
            'quantity' => $newQty,
            'stock_value' => $newValue,
            'wac' => $wac,
            'last_movement_id' => $movement->getKey(),
        ])->save();

        return $movement;
    }

    private static function assertInTransaction(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new StockException('Stock may only be posted inside a database transaction.');
        }
    }

    private static function assertPositive(string $quantity): void
    {
        if (! is_numeric($quantity) || bccomp($quantity, '0', self::QTY) <= 0) {
            throw new StockException('Quantity must be greater than zero.');
        }
    }

    /**
     * Re-derive an item's balance from the ledger (for reconciliation checks / tests).
     *
     * @return array{quantity: string, stock_value: string}
     */
    public static function derive(Item $item): array
    {
        $row = StockMovement::query()
            ->where('item_id', $item->getKey())
            ->selectRaw('COALESCE(SUM(quantity_in),0) AS qin, COALESCE(SUM(quantity_out),0) AS qout, COALESCE(SUM(value_change),0) AS val')
            ->first();

        return [
            'quantity' => bcsub((string) $row->qin, (string) $row->qout, self::QTY),
            'stock_value' => bcadd((string) $row->val, '0', self::COST),
        ];
    }
}
