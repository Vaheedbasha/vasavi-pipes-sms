<?php

namespace App\Reports\Registers;

use App\Reports\Report;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Export of the Inward list: every voucher line with the voucher's supplier, invoice and status (drafts and reversals included). */
class InwardRegisterReport extends Report
{
    public function key(): string
    {
        return 'inward-register';
    }

    public function title(): string
    {
        return 'Inward Register';
    }

    public function description(): string
    {
        return 'Every Inward voucher line with its supplier, invoice and status.';
    }

    public function filterKeys(): array
    {
        return ['status', 'supplier_id', 'item_id', 'from', 'to'];
    }

    protected function definitions(): array
    {
        return [
            'voucher' => ['label' => 'Voucher', 'expr' => 't.code', 'searchable' => true],
            'date' => ['label' => 'Received', 'expr' => 't.transaction_date', 'type' => 'date'],
            'supplier' => ['label' => 'Supplier', 'expr' => 's.name', 'searchable' => true],
            'invoice_number' => ['label' => 'Invoice no.', 'expr' => 't.invoice_number', 'searchable' => true],
            'invoice_date' => ['label' => 'Invoice date', 'expr' => 't.invoice_date', 'type' => 'date'],
            'status' => ['label' => 'Status', 'expr' => 'CONCAT(UPPER(LEFT(t.status, 1)), SUBSTRING(t.status, 2))'],
            'item' => ['label' => 'Item', 'expr' => "CONCAT(i.code, ' – ', i.name)"],
            'category' => ['label' => 'Category', 'expr' => 'c.name'],
            'quantity' => ['label' => 'Quantity', 'expr' => 'l.quantity', 'type' => 'qty'],
            'uom' => ['label' => 'UOM', 'expr' => 'u.name'],
            'unit_cost' => ['label' => 'Unit cost', 'expr' => 'l.unit_cost', 'type' => 'money', 'admin' => true],
            'line_total' => ['label' => 'Line total', 'expr' => 'l.line_total', 'type' => 'money', 'admin' => true],
            'entered_by' => ['label' => 'Entered by', 'expr' => 'cu.name'],
            'posted_at' => ['label' => 'Posted at', 'expr' => 't.posted_at', 'type' => 'datetime'],
            'reversal_reason' => ['label' => 'Reversal reason', 'expr' => 't.reversal_reason'],
        ];
    }

    protected function base(): Builder
    {
        return DB::table('inward_lines as l')
            ->join('inward_transactions as t', 't.id', '=', 'l.inward_transaction_id')
            ->join('suppliers as s', 's.id', '=', 't.supplier_id')
            ->join('items as i', 'i.id', '=', 'l.item_id')
            ->join('categories as c', 'c.id', '=', 'i.category_id')
            ->join('uoms as u', 'u.id', '=', 'l.uom_id')
            ->leftJoin('users as cu', 'cu.id', '=', 't.created_by');
    }

    protected function applyFilters(Builder $query, array $filters): void
    {
        $query->when($filters['status'] ?? null, fn ($q, $v) => $q->where('t.status', $v))
            ->when($filters['supplier_id'] ?? null, fn ($q, $v) => $q->where('t.supplier_id', $v))
            ->when($filters['item_id'] ?? null, fn ($q, $v) => $q->where('l.item_id', $v));
        $this->period($query, 't.transaction_date', $filters);
    }

    protected function defaultOrder(): string
    {
        return 't.transaction_date DESC, t.id DESC, l.id ASC';
    }
}
