<?php

namespace App\Reports;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class InwardReport extends Report
{
    public function key(): string
    {
        return 'inward';
    }

    public function title(): string
    {
        return 'Inward';
    }

    public function description(): string
    {
        return 'Posted supplier receipts, line by line.';
    }

    public function filterKeys(): array
    {
        return ['period', 'supplier_id', 'category_id', 'item_id', 'uom_id'];
    }

    protected function definitions(): array
    {
        return [
            'date' => ['label' => 'Received', 'expr' => 't.transaction_date', 'type' => 'date'],
            'voucher' => ['label' => 'Voucher', 'expr' => 't.code', 'searchable' => true],
            'supplier' => ['label' => 'Supplier', 'expr' => 's.name', 'searchable' => true],
            'invoice_number' => ['label' => 'Invoice no.', 'expr' => 't.invoice_number', 'searchable' => true],
            'item' => ['label' => 'Item', 'expr' => "CONCAT(i.code, ' – ', i.name)", 'searchable' => true],
            'category' => ['label' => 'Category', 'expr' => 'c.name'],
            'quantity' => ['label' => 'Quantity', 'expr' => 'l.quantity', 'type' => 'qty'],
            'uom' => ['label' => 'UOM', 'expr' => 'u.name'],
            'unit_cost' => ['label' => 'Unit cost', 'expr' => 'l.unit_cost', 'type' => 'money', 'admin' => true],
            'line_total' => ['label' => 'Line total', 'expr' => 'l.line_total', 'type' => 'money', 'admin' => true],
        ];
    }

    public function links(): array
    {
        return ['supplier' => ['supplier', 't.supplier_id'], 'item' => ['item', 'l.item_id']];
    }

    protected function base(): Builder
    {
        return DB::table('inward_lines as l')
            ->join('inward_transactions as t', 't.id', '=', 'l.inward_transaction_id')
            ->join('suppliers as s', 's.id', '=', 't.supplier_id')
            ->join('items as i', 'i.id', '=', 'l.item_id')
            ->join('categories as c', 'c.id', '=', 'i.category_id')
            ->join('uoms as u', 'u.id', '=', 'l.uom_id')
            ->where('t.status', 'posted');
    }

    protected function applyFilters(Builder $query, array $filters): void
    {
        $this->period($query, 't.transaction_date', $filters);
        $query->when($filters['supplier_id'] ?? null, fn ($q, $v) => $q->where('t.supplier_id', $v))
            ->when($filters['category_id'] ?? null, fn ($q, $v) => $q->where('i.category_id', $v))
            ->when($filters['item_id'] ?? null, fn ($q, $v) => $q->where('l.item_id', $v))
            ->when($filters['uom_id'] ?? null, fn ($q, $v) => $q->where('l.uom_id', $v));
    }

    protected function defaultOrder(): string
    {
        return 't.transaction_date DESC, l.id DESC';
    }
}
