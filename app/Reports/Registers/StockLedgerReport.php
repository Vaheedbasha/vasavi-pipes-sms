<?php

namespace App\Reports\Registers;

use App\Enums\MovementType;
use App\Models\InwardTransaction;
use App\Models\OpeningStock;
use App\Models\OutwardVoucher;
use App\Reports\Report;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Export of the Stock Ledger: every stock movement with the voucher that caused it. Cost and value columns are Admin only. */
class StockLedgerReport extends Report
{
    public function key(): string
    {
        return 'stock-ledger';
    }

    public function title(): string
    {
        return 'Stock Ledger';
    }

    public function description(): string
    {
        return 'Every stock movement, in the order it was posted.';
    }

    public function filterKeys(): array
    {
        return ['item_id', 'movement_type', 'from', 'to'];
    }

    protected function definitions(): array
    {
        $label = 'CASE m.movement_type';
        foreach (MovementType::cases() as $case) {
            $label .= " WHEN '{$case->value}' THEN '".str_replace("'", "''", $case->label())."'";
        }
        $label .= ' ELSE m.movement_type END';

        return [
            'date' => ['label' => 'Date', 'expr' => 'm.transaction_date', 'type' => 'date'],
            'entered_at' => ['label' => 'Entered at', 'expr' => 'm.entered_at', 'type' => 'datetime'],
            'item' => ['label' => 'Item', 'expr' => "CONCAT(i.code, ' – ', i.name)", 'searchable' => true],
            'category' => ['label' => 'Category', 'expr' => 'c.name'],
            'movement' => ['label' => 'Type', 'expr' => $label],
            'voucher' => ['label' => 'Voucher', 'expr' => "COALESCE(it.code, ot.code, os.code, '')"],
            'quantity_in' => ['label' => 'In', 'expr' => 'm.quantity_in', 'type' => 'qty'],
            'quantity_out' => ['label' => 'Out', 'expr' => 'm.quantity_out', 'type' => 'qty'],
            'balance' => ['label' => 'Balance', 'expr' => 'm.balance_after', 'type' => 'qty'],
            'uom' => ['label' => 'UOM', 'expr' => 'u.name'],
            'unit_cost' => ['label' => 'Unit cost', 'expr' => 'm.unit_cost', 'type' => 'money', 'admin' => true],
            'value_change' => ['label' => 'Value change', 'expr' => 'm.value_change', 'type' => 'money', 'admin' => true],
            'value_after' => ['label' => 'Value after', 'expr' => 'm.value_after', 'type' => 'money', 'admin' => true],
            'entered_by' => ['label' => 'Entered by', 'expr' => 'cu.name'],
            'reason' => ['label' => 'Reason', 'expr' => 'm.reason'],
        ];
    }

    protected function base(): Builder
    {
        return DB::table('stock_movements as m')
            ->join('items as i', 'i.id', '=', 'm.item_id')
            ->join('categories as c', 'c.id', '=', 'i.category_id')
            ->join('uoms as u', 'u.id', '=', 'i.uom_id')
            ->leftJoin('users as cu', 'cu.id', '=', 'm.created_by')
            ->leftJoin('inward_transactions as it', fn ($j) => $j->on('it.id', '=', 'm.source_id')->where('m.source_type', InwardTransaction::class))
            ->leftJoin('outward_vouchers as ot', fn ($j) => $j->on('ot.id', '=', 'm.source_id')->where('m.source_type', OutwardVoucher::class))
            ->leftJoin('opening_stocks as os', fn ($j) => $j->on('os.id', '=', 'm.source_id')->where('m.source_type', OpeningStock::class));
    }

    protected function applyFilters(Builder $query, array $filters): void
    {
        $query->when($filters['item_id'] ?? null, fn ($q, $v) => $q->where('m.item_id', $v))
            ->when($filters['movement_type'] ?? null, fn ($q, $v) => $q->where('m.movement_type', $v));
        $this->period($query, 'm.transaction_date', $filters);
    }

    protected function defaultOrder(): string
    {
        return 'm.id DESC';
    }
}
