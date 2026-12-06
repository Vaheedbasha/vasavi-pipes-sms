<?php

namespace App\Reports;

use App\Enums\MovementType;
use App\Models\DepartmentReturn;
use App\Models\InwardTransaction;
use App\Models\OpeningStock;
use App\Models\OutwardVoucher;
use App\Models\StockVerification;
use App\Models\SupplierReturn;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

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
        return 'Every posted stock movement with running balance and the responsible user.';
    }

    public function filterKeys(): array
    {
        return ['period', 'category_id', 'item_id', 'movement_type'];
    }

    /** @return array<string, string> */
    public static function typeOptions(): array
    {
        return collect(MovementType::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }

    protected function definitions(): array
    {
        $type = collect(MovementType::cases())
            ->map(fn ($c) => "WHEN '{$c->value}' THEN '{$c->label()}'")->implode(' ');

        return [
            'date' => ['label' => 'Date', 'expr' => 'sm.transaction_date', 'type' => 'date'],
            'entered_at' => ['label' => 'Entered at', 'expr' => 'sm.entered_at', 'type' => 'datetime'],
            'item' => ['label' => 'Item', 'expr' => "CONCAT(i.code, ' – ', i.name)", 'searchable' => true],
            'category' => ['label' => 'Category', 'expr' => 'c.name'],
            'type' => ['label' => 'Type', 'expr' => "CASE sm.movement_type {$type} END"],
            'reference' => ['label' => 'Reference', 'expr' => 'COALESCE(inw.code, outw.code, os.code, dr.code, sr.code, sv.code)', 'searchable' => true],
            'quantity_in' => ['label' => 'In', 'expr' => 'sm.quantity_in', 'type' => 'qty'],
            'quantity_out' => ['label' => 'Out', 'expr' => 'sm.quantity_out', 'type' => 'qty'],
            'balance_after' => ['label' => 'Balance', 'expr' => 'sm.balance_after', 'type' => 'qty'],
            'user' => ['label' => 'By', 'expr' => 'usr.name'],
            'unit_cost' => ['label' => 'Unit cost', 'expr' => 'sm.unit_cost', 'type' => 'money', 'admin' => true],
            'value_change' => ['label' => 'Value change', 'expr' => 'sm.value_change', 'type' => 'money', 'admin' => true],
            'value_after' => ['label' => 'Stock value', 'expr' => 'sm.value_after', 'type' => 'money', 'admin' => true],
        ];
    }

    protected function base(): Builder
    {
        $query = DB::table('stock_movements as sm')
            ->join('items as i', 'i.id', '=', 'sm.item_id')
            ->join('categories as c', 'c.id', '=', 'i.category_id')
            ->join('users as usr', 'usr.id', '=', 'sm.created_by');

        foreach ([
            ['inward_transactions', 'inw', InwardTransaction::class],
            ['outward_vouchers', 'outw', OutwardVoucher::class],
            ['opening_stocks', 'os', OpeningStock::class],
            ['department_returns', 'dr', DepartmentReturn::class],
            ['supplier_returns', 'sr', SupplierReturn::class],
            ['stock_verifications', 'sv', StockVerification::class],
        ] as [$table, $alias, $model]) {
            $query->leftJoin("{$table} as {$alias}", function ($join) use ($alias, $model) {
                $join->on("{$alias}.id", '=', 'sm.source_id')->where('sm.source_type', '=', $model);
            });
        }

        return $query;
    }

    protected function applyFilters(Builder $query, array $filters): void
    {
        $this->period($query, 'sm.transaction_date', $filters);
        $query->when($filters['category_id'] ?? null, fn ($q, $v) => $q->where('i.category_id', $v))
            ->when($filters['item_id'] ?? null, fn ($q, $v) => $q->where('sm.item_id', $v))
            ->when($filters['movement_type'] ?? null, fn ($q, $v) => $q->where('sm.movement_type', $v));
    }

    protected function defaultOrder(): string
    {
        return 'sm.id DESC';
    }
}
