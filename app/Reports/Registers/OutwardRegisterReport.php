<?php

namespace App\Reports\Registers;

use App\Reports\Report;
use App\Services\Analytics\ConsumptionAnalytics;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Export of the Outward list: every voucher line with its department, machine, requester and status (drafts and reversals included). */
class OutwardRegisterReport extends Report
{
    public function key(): string
    {
        return 'outward-register';
    }

    public function title(): string
    {
        return 'Outward Register';
    }

    public function description(): string
    {
        return 'Every Outward voucher line with its department, machine and status.';
    }

    public function filterKeys(): array
    {
        return ['status', 'department_id', 'item_id', 'from', 'to'];
    }

    protected function definitions(): array
    {
        return [
            'voucher' => ['label' => 'Voucher', 'expr' => 'v.code', 'searchable' => true],
            'date' => ['label' => 'Issued', 'expr' => 'v.transaction_date', 'type' => 'date'],
            'department' => ['label' => 'Department', 'expr' => 'd.name', 'searchable' => true],
            'machine' => ['label' => 'Machine', 'expr' => "COALESCE(m.name, '".ConsumptionAnalytics::NOT_SPECIFIED."')"],
            'requested_by' => ['label' => 'Requested by', 'expr' => 'v.requested_by', 'searchable' => true],
            'status' => ['label' => 'Status', 'expr' => 'CONCAT(UPPER(LEFT(v.status, 1)), SUBSTRING(v.status, 2))'],
            'item' => ['label' => 'Item', 'expr' => "CONCAT(i.code, ' – ', i.name)"],
            'category' => ['label' => 'Category', 'expr' => 'c.name'],
            'quantity' => ['label' => 'Quantity', 'expr' => 'l.quantity', 'type' => 'qty'],
            'uom' => ['label' => 'UOM', 'expr' => 'u.name'],
            'unit_cost' => ['label' => 'Unit cost', 'expr' => 'l.unit_cost', 'type' => 'money', 'admin' => true],
            'issue_value' => ['label' => 'Issue value', 'expr' => 'l.issue_value', 'type' => 'money', 'admin' => true],
            'entered_by' => ['label' => 'Entered by', 'expr' => 'cu.name'],
            'posted_at' => ['label' => 'Posted at', 'expr' => 'v.posted_at', 'type' => 'datetime'],
            'reversal_reason' => ['label' => 'Reversal reason', 'expr' => 'v.reversal_reason'],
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
            ->leftJoin('users as cu', 'cu.id', '=', 'v.created_by');
    }

    protected function applyFilters(Builder $query, array $filters): void
    {
        $query->when($filters['status'] ?? null, fn ($q, $v) => $q->where('v.status', $v))
            ->when($filters['department_id'] ?? null, fn ($q, $v) => $q->where('v.department_id', $v))
            ->when($filters['item_id'] ?? null, fn ($q, $v) => $q->where('l.item_id', $v));
        $this->period($query, 'v.transaction_date', $filters);
    }

    protected function defaultOrder(): string
    {
        return 'v.transaction_date DESC, v.id DESC, l.id ASC';
    }
}
