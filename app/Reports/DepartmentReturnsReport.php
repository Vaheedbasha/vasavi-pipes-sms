<?php

namespace App\Reports;

use App\Services\ConsumptionReport;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class DepartmentReturnsReport extends Report
{
    public function key(): string
    {
        return 'department-returns';
    }

    public function title(): string
    {
        return 'Department Returns';
    }

    public function description(): string
    {
        return 'Posted returns from departments with received, accepted and rejected quantities.';
    }

    public function filterKeys(): array
    {
        return ['period', 'department_id', 'machine_id', 'category_id', 'item_id'];
    }

    protected function definitions(): array
    {
        return [
            'date' => ['label' => 'Returned', 'expr' => 'r.transaction_date', 'type' => 'date'],
            'return_code' => ['label' => 'Return', 'expr' => 'r.code', 'searchable' => true],
            'outward' => ['label' => 'Outward', 'expr' => 'v.code', 'searchable' => true],
            'department' => ['label' => 'Department', 'expr' => 'd.name', 'searchable' => true],
            'machine' => ['label' => 'Machine', 'expr' => "COALESCE(m.name, '".ConsumptionReport::NOT_SPECIFIED."')"],
            'item' => ['label' => 'Item', 'expr' => "CONCAT(i.code, ' – ', i.name)", 'searchable' => true],
            'category' => ['label' => 'Category', 'expr' => 'c.name'],
            'received' => ['label' => 'Received', 'expr' => 'rl.received_quantity', 'type' => 'qty'],
            'accepted' => ['label' => 'Accepted', 'expr' => 'rl.accepted_quantity', 'type' => 'qty'],
            'rejected' => ['label' => 'Rejected', 'expr' => 'rl.rejected_quantity', 'type' => 'qty'],
            'reason' => ['label' => 'Reason', 'expr' => 'r.reason', 'searchable' => true, 'sortable' => false],
            'return_value' => ['label' => 'Restocked value', 'expr' => 'rl.return_value', 'type' => 'money', 'admin' => true],
        ];
    }

    protected function base(): Builder
    {
        return DB::table('department_return_lines as rl')
            ->join('department_returns as r', 'r.id', '=', 'rl.department_return_id')
            ->join('outward_vouchers as v', 'v.id', '=', 'r.outward_voucher_id')
            ->join('outward_lines as l', 'l.id', '=', 'rl.outward_line_id')
            ->join('departments as d', 'd.id', '=', 'r.department_id')
            ->leftJoin('machines as m', 'm.id', '=', 'l.machine_id')
            ->join('items as i', 'i.id', '=', 'rl.item_id')
            ->join('categories as c', 'c.id', '=', 'i.category_id')
            ->where('r.status', 'posted');
    }

    protected function applyFilters(Builder $query, array $filters): void
    {
        $this->period($query, 'r.transaction_date', $filters);
        $this->machineFilter($query, 'l.machine_id', $filters);
        $query->when($filters['department_id'] ?? null, fn ($q, $v) => $q->where('r.department_id', $v))
            ->when($filters['category_id'] ?? null, fn ($q, $v) => $q->where('i.category_id', $v))
            ->when($filters['item_id'] ?? null, fn ($q, $v) => $q->where('rl.item_id', $v));
    }

    protected function defaultOrder(): string
    {
        return 'r.transaction_date DESC, rl.id DESC';
    }
}
