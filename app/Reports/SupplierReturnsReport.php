<?php

namespace App\Reports;

use App\Enums\SupplierReturnStatus;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class SupplierReturnsReport extends Report
{
    private const DATE = 'COALESCE(sr.dispatch_date, DATE(sr.created_at))';

    public function key(): string
    {
        return 'supplier-returns';
    }

    public function title(): string
    {
        return 'Supplier Returns';
    }

    public function description(): string
    {
        return 'Supplier returns past draft stage, with approval and dispatch status.';
    }

    public function filterKeys(): array
    {
        return ['period', 'supplier_id', 'category_id', 'item_id', 'status'];
    }

    /** @return array<string, string> */
    public static function statusOptions(): array
    {
        return collect(SupplierReturnStatus::cases())
            ->reject(fn ($c) => $c === SupplierReturnStatus::Draft)
            ->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }

    protected function definitions(): array
    {
        return [
            'date' => ['label' => 'Date', 'expr' => self::DATE, 'type' => 'date'],
            'return_code' => ['label' => 'Return', 'expr' => 'sr.code', 'searchable' => true],
            'status' => ['label' => 'Status', 'expr' => 'sr.status'],
            'supplier' => ['label' => 'Supplier', 'expr' => 's.name', 'searchable' => true],
            'inward' => ['label' => 'Original Inward', 'expr' => 't.code', 'searchable' => true],
            'item' => ['label' => 'Item', 'expr' => "CONCAT(i.code, ' – ', i.name)", 'searchable' => true],
            'category' => ['label' => 'Category', 'expr' => 'c.name'],
            'quantity' => ['label' => 'Quantity', 'expr' => 'srl.quantity', 'type' => 'qty'],
            'credit_note' => ['label' => 'Credit note', 'expr' => "COALESCE(sr.credit_note_reference, '')", 'searchable' => true],
            'reason' => ['label' => 'Reason', 'expr' => 'sr.reason', 'searchable' => true, 'sortable' => false],
            'return_value' => ['label' => 'Value', 'expr' => 'srl.return_value', 'type' => 'money', 'admin' => true],
        ];
    }

    protected function base(): Builder
    {
        return DB::table('supplier_return_lines as srl')
            ->join('supplier_returns as sr', 'sr.id', '=', 'srl.supplier_return_id')
            ->join('suppliers as s', 's.id', '=', 'sr.supplier_id')
            ->join('inward_transactions as t', 't.id', '=', 'sr.inward_transaction_id')
            ->join('items as i', 'i.id', '=', 'srl.item_id')
            ->join('categories as c', 'c.id', '=', 'i.category_id')
            ->where('sr.status', '!=', SupplierReturnStatus::Draft->value);
    }

    protected function applyFilters(Builder $query, array $filters): void
    {
        $this->period($query, self::DATE, $filters);
        $query->when($filters['supplier_id'] ?? null, fn ($q, $v) => $q->where('sr.supplier_id', $v))
            ->when($filters['category_id'] ?? null, fn ($q, $v) => $q->where('i.category_id', $v))
            ->when($filters['item_id'] ?? null, fn ($q, $v) => $q->where('srl.item_id', $v))
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('sr.status', $v));
    }

    protected function defaultOrder(): string
    {
        return self::DATE.' DESC, srl.id DESC';
    }
}
