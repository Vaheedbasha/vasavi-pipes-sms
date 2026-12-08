<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * One-off clean-up: removes the ledger rows left behind by the removed Department Returns, Supplier Returns and
 * Stock Verification modules (docs/08, 2026-12-07) and rebuilds everything that depended on them.
 *
 * Stock is a chain: every ledger row stores the balance and value after it, and an Outward is valued at the WAC at
 * the moment it was posted. Taking rows out of the middle therefore means replaying the whole chain per item, in
 * posting order, and re-deriving the later rows, the Outward line costs and the item balance. The replay uses the same
 * rules as StockLedger (WAC issues, exact-value reversals, nothing negative, value cleared when stock reaches zero).
 *
 * If removing the rows would leave an Outward that can no longer be covered (it had been served from stock that only
 * existed because of a return or an adjustment), the purge refuses. With $dropUncovered it removes those Outward
 * lines instead (and the voucher when that was its last line), which is a deliberate, reported data deletion.
 */
class LegacyLedgerPurge
{
    public const LEGACY_TYPES = ['adjustment', 'department_return', 'supplier_return'];

    /**
     * @return array{
     *     applied: bool, blocked: bool, legacy_rows: int, by_type: array<string, int>, items: int, rewritten: int,
     *     outward_lines_refreshed: int, uncovered: list<array{movement_id: int, item: string, voucher: ?string, quantity: string, available: string}>,
     *     dropped_lines: int, removed_vouchers: list<string>, attachments: list<string>, message: string
     * }
     */
    public static function run(bool $apply, bool $dropUncovered = false): array
    {
        $result = [
            'applied' => false, 'blocked' => false, 'legacy_rows' => 0, 'by_type' => [], 'items' => 0, 'rewritten' => 0,
            'outward_lines_refreshed' => 0, 'uncovered' => [], 'dropped_lines' => 0, 'removed_vouchers' => [], 'attachments' => [],
            'message' => '',
        ];

        $legacy = DB::table('stock_movements')->whereIn('movement_type', self::LEGACY_TYPES);
        $result['legacy_rows'] = (clone $legacy)->count();

        if ($result['legacy_rows'] === 0) {
            $result['message'] = 'No ledger rows from the removed modules were found. Nothing to do.';

            return $result;
        }

        $result['by_type'] = (clone $legacy)->selectRaw('movement_type, COUNT(*) AS n')->groupBy('movement_type')->pluck('n', 'movement_type')->map(fn ($n) => (int) $n)->all();
        $touched = (clone $legacy)->distinct()->pluck('item_id')->all();

        DB::beginTransaction();

        try {
            (clone $legacy)->delete();

            while (true) {
                $pass = self::replay($touched);
                $result['items'] = $pass['items'];
                $result['rewritten'] += $pass['rewritten'];
                $result['outward_lines_refreshed'] += $pass['lines'];

                if ($pass['uncovered'] === []) {
                    break;
                }

                if (! $dropUncovered) {
                    $result['blocked'] = true;
                    $result['uncovered'] = self::describe($pass['uncovered']);
                    $result['message'] = 'Blocked: removing these rows would leave Outward lines without stock. Nothing was changed. Re-run with --drop-uncovered to remove those Outward lines too.';
                    DB::rollBack();

                    return $result;
                }

                foreach (array_keys($pass['uncovered']) as $movementId) {
                    if (! self::dropOutward($movementId, $result)) {
                        $result['blocked'] = true;
                        $result['uncovered'] = self::describe($pass['uncovered']);
                        $result['message'] = 'Blocked: an uncovered movement is not a plain Outward line (or has been reversed), so it cannot be dropped automatically. Nothing was changed.';
                        DB::rollBack();

                        return $result;
                    }
                }
            }

            if ($apply) {
                DB::commit();
                $result['applied'] = true;
                $result['message'] = 'Done. The ledger rows from the removed modules were deleted and stock, costs and Outward values were rebuilt.';
                AuditLogger::record('ledger.legacy_purged', null, null, [
                    'removed_rows' => $result['legacy_rows'], 'by_type' => $result['by_type'], 'dropped_outward_lines' => $result['dropped_lines'],
                    'removed_vouchers' => $result['removed_vouchers'],
                ]);
            } else {
                DB::rollBack();
                $result['message'] = 'Dry run only: nothing was changed. Re-run with --force to apply.';
            }
        } catch (\Throwable $e) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            throw $e;
        }

        return $result;
    }

    /**
     * Replays every item that has ledger rows (plus the touched ones) in posting order.
     *
     * @param  list<int>  $touched
     * @return array{items: int, rewritten: int, lines: int, uncovered: array<int, string>} uncovered: movement id => quantity that was available
     */
    private static function replay(array $touched): array
    {
        $itemIds = DB::table('stock_movements')->distinct()->pluck('item_id')->merge($touched)->unique()->values();
        $rewritten = 0;
        $lines = 0;
        $uncovered = [];

        foreach ($itemIds as $itemId) {
            $qty = '0';
            $val = '0';
            $newValue = [];

            foreach (DB::table('stock_movements')->where('item_id', $itemId)->orderBy('id')->get() as $m) {
                $unit = $m->unit_cost;
                $change = $m->value_change;

                if (bccomp($m->quantity_in, '0', 2) > 0) {
                    if ($m->reverses_movement_id && isset($newValue[$m->reverses_movement_id])) {
                        // Reversal of an issue: puts back exactly the value that issue removed.
                        $change = bcmul('-1', $newValue[$m->reverses_movement_id], 6);
                        $unit = bcdiv($change, $m->quantity_in, 6);
                    }
                    $qty = bcadd($qty, $m->quantity_in, 2);
                    $val = bcadd($val, $change, 6);
                } else {
                    $wac = bccomp($qty, '0', 2) > 0 ? bcdiv($val, $qty, 6) : '0';
                    $after = bcsub($qty, $m->quantity_out, 2);

                    if (bccomp($after, '0', 2) < 0) {
                        $uncovered[(int) $m->id] = $qty;
                        $after = '0';
                    }

                    $unit = $wac;
                    $out = bccomp($after, '0', 2) === 0 ? $val : bcmul($m->quantity_out, $unit, 6);
                    $change = bcsub('0', $out, 6);
                    $qty = $after;
                    $val = bcsub($val, $out, 6);
                }

                $newValue[$m->id] = $change;

                if (bccomp($change, $m->value_change, 6) !== 0 || bccomp($qty, $m->balance_after, 2) !== 0
                    || bccomp($val, $m->value_after, 6) !== 0 || bccomp($unit, $m->unit_cost, 6) !== 0) {
                    $rewritten++;
                    DB::table('stock_movements')->where('id', $m->id)->update([
                        'value_change' => $change, 'balance_after' => $qty, 'value_after' => $val, 'unit_cost' => $unit,
                    ]);

                    if ($m->movement_type === 'outward') {
                        $lines += DB::table('outward_lines')->where('stock_movement_id', $m->id)
                            ->update(['unit_cost' => $unit, 'issue_value' => bcmul('-1', $change, 6)]);
                    }
                }
            }

            DB::table('item_balances')->updateOrInsert(['item_id' => $itemId], [
                'quantity' => $qty,
                'stock_value' => $val,
                'wac' => bccomp($qty, '0', 2) > 0 ? bcdiv($val, $qty, 6) : '0',
                'last_movement_id' => DB::table('stock_movements')->where('item_id', $itemId)->max('id'),
                'updated_at' => now(),
            ]);
        }

        return ['items' => $itemIds->count(), 'rewritten' => $rewritten, 'lines' => $lines, 'uncovered' => $uncovered];
    }

    /** @param  array<string, mixed>  $result */
    private static function dropOutward(int $movementId, array &$result): bool
    {
        $movement = DB::table('stock_movements')->where('id', $movementId)->first();
        $line = DB::table('outward_lines')->where('stock_movement_id', $movementId)->first();

        if (! $movement || $movement->movement_type !== 'outward' || ! $line
            || DB::table('stock_movements')->where('reverses_movement_id', $movementId)->exists()) {
            return false;
        }

        DB::table('outward_lines')->where('id', $line->id)->delete();
        $result['dropped_lines']++;

        if (! DB::table('outward_lines')->where('outward_voucher_id', $line->outward_voucher_id)->exists()) {
            $voucher = DB::table('outward_vouchers')->where('id', $line->outward_voucher_id)->first();
            foreach (DB::table('outward_attachments')->where('outward_voucher_id', $line->outward_voucher_id)->pluck('path') as $path) {
                $result['attachments'][] = $path;
            }
            DB::table('outward_attachments')->where('outward_voucher_id', $line->outward_voucher_id)->delete();
            DB::table('outward_vouchers')->where('id', $line->outward_voucher_id)->delete();
            $result['removed_vouchers'][] = $voucher->code ?? '#'.$line->outward_voucher_id;
        }

        DB::table('stock_movements')->where('id', $movementId)->delete();

        return true;
    }

    /**
     * @param  array<int, string>  $available  movement id => quantity that was on hand
     * @return list<array{movement_id: int, item: string, voucher: ?string, quantity: string, available: string}>
     */
    private static function describe(array $available): array
    {
        return DB::table('stock_movements as m')
            ->join('items as i', 'i.id', '=', 'm.item_id')
            ->leftJoin('outward_lines as l', 'l.stock_movement_id', '=', 'm.id')
            ->leftJoin('outward_vouchers as v', 'v.id', '=', 'l.outward_voucher_id')
            ->whereIn('m.id', array_keys($available))
            ->orderBy('m.id')
            ->get(['m.id', 'i.code', 'i.name', 'v.code as voucher', 'm.quantity_out'])
            ->map(fn ($r) => [
                'movement_id' => (int) $r->id, 'item' => $r->code.' '.$r->name, 'voucher' => $r->voucher,
                'quantity' => (string) $r->quantity_out, 'available' => (string) $available[(int) $r->id],
            ])->all();
    }
}
