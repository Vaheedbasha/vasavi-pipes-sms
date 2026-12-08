<?php

namespace App\Reports\Registers;

use App\Reports\Report;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Export of the Opening Stock list: every line of every opening-stock voucher (drafts and reversals included). */
class OpeningStockRegisterReport extends Report
{
    public function key(): string
    {
        return 'opening-stock-register';
    }

    public function title(): string
    {
        return 'Opening Stock Register';
    }

    public function description(): string
    {
        return 'Every Opening Stock voucher line with its status.';
    }

    public function filterKeys(): array
    {
        return ['status', 'from', 'to'];
    }

    protected function definitions(): array
    {
        return [
            'voucher' => ['label' => 'Voucher', 'expr' => 'o.code', 'searchable' => true],
            'date' => ['label' => 'As of', 'expr' => 'o.transaction_date', 'type' => 'date'],
            'status' => ['label' => 'Status', 'expr' => 'CONCAT(UPPER(LEFT(o.status, 1)), SUBSTRING(o.status, 2))'],
            'item' => ['label' => 'Item', 'expr' => "CONCAT(i.code, ' – ', i.name)"],
            'category' => ['label' => 'Category', 'expr' => 'c.name'],
            'quantity' => ['label' => 'Quantity', 'expr' => 'l.quantity', 'type' => 'qty'],
            'uom' => ['label' => 'UOM', 'expr' => 'u.name'],
            'unit_cost' => ['label' => 'Unit cost', 'expr' => 'l.unit_cost', 'type' => 'money', 'admin' => true],
            'total_value' => ['label' => 'Total value', 'expr' => 'l.total_value', 'type' => 'money', 'admin' => true],
            'notes' => ['label' => 'Notes', 'expr' => 'o.notes', 'searchable' => true],
            'entered_by' => ['label' => 'Entered by', 'expr' => 'cu.name'],
            'posted_at' => ['label' => 'Posted at', 'expr' => 'o.posted_at', 'type' => 'datetime'],
            'reversal_reason' => ['label' => 'Reversal reason', 'expr' => 'o.reversal_reason'],
        ];
    }

    protected function base(): Builder
    {
        return DB::table('opening_stock_lines as l')
            ->join('opening_stocks as o', 'o.id', '=', 'l.opening_stock_id')
            ->join('items as i', 'i.id', '=', 'l.item_id')
            ->join('categories as c', 'c.id', '=', 'i.category_id')
            ->join('uoms as u', 'u.id', '=', 'i.uom_id')
            ->leftJoin('users as cu', 'cu.id', '=', 'o.created_by');
    }

    protected function applyFilters(Builder $query, array $filters): void
    {
        $query->when($filters['status'] ?? null, fn ($q, $v) => $q->where('o.status', $v));
        $this->period($query, 'o.transaction_date', $filters);
    }

    protected function defaultOrder(): string
    {
        return 'o.transaction_date DESC, o.id DESC, l.id ASC';
    }
}
