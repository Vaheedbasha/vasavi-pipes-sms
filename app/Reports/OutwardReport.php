<?php

namespace App\Reports;

use App\Services\ConsumptionReport;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class OutwardReport extends Report
{
    public function key(): string
    {
        return 'outward';
    }

    public function title(): string
    {
        return 'Outward';
    }

    public function description(): string
    {
        return 'Posted issues to departments, line by line.';
    }

    public function filterKeys(): array
    {
        return ['period', 'department_id', 'machine_id', 'category_id', 'item_id'];
    }

    protected function definitions(): array
    {
        return [
            'date' => ['label' => 'Issued', 'expr' => 'v.transaction_date', 'type' => 'date'],
            'voucher' => ['label' => 'Voucher', 'expr' => 'v.code', 'searchable' => true],
            'department' => ['label' => 'Department', 'expr' => 'd.name', 'searchable' => true],
            'machine' => ['label' => 'Machine', 'expr' => "COALESCE(m.name, '".ConsumptionReport::NOT_SPECIFIED."')", 'searchable' => true],
            'requested_by' => ['label' => 'Requested by', 'expr' => 'v.requested_by', 'searchable' => true],
            'item' => ['label' => 'Item', 'expr' => "CONCAT(i.code, ' – ', i.name)", 'searchable' => true],
            'category' => ['label' => 'Category', 'expr' => 'c.name'],
            'quantity' => ['label' => 'Quantity', 'expr' => 'l.quantity', 'type' => 'qty'],
            'uom' => ['label' => 'UOM', 'expr' => 'u.name'],
            'issue_value' => ['label' => 'Issue value', 'expr' => 'l.issue_value', 'type' => 'money', 'admin' => true],
        ];
    }

    protected function base(): Builder
    {
        return DB::table('outward_lines as l')
            ->join('outward_vouchers as v', 'v.id', '=', 'l.outward_voucher_id')
            ->join('departments as d', 'd.id', '=', 'v.department_id')
            ->leftJoin('machines as m', 'm.id', '=', 'l.machine_id')
            ->join('items as i', 'i.id', '=', 'l.item_id')
            ->join('categories as c', 'c.id', '=', 'i.category_id')
            ->join('uoms as u', 'u.id', '=', 'l.uom_id')
            ->where('v.status', 'posted');
    }

    protected function applyFilters(Builder $query, array $filters): void
    {
        $this->period($query, 'v.transaction_date', $filters);
        $this->machineFilter($query, 'l.machine_id', $filters);
        $query->when($filters['department_id'] ?? null, fn ($q, $v) => $q->where('v.department_id', $v))
            ->when($filters['category_id'] ?? null, fn ($q, $v) => $q->where('i.category_id', $v))
            ->when($filters['item_id'] ?? null, fn ($q, $v) => $q->where('l.item_id', $v));
    }

    protected function defaultOrder(): string
    {
        return 'v.transaction_date DESC, l.id DESC';
    }
}
