<?php

namespace App\Reports;

use App\Enums\VerificationStatus;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class StockVerificationReport extends Report
{
    public function key(): string
    {
        return 'stock-verification';
    }

    public function title(): string
    {
        return 'Stock Adjustments / Verification';
    }

    public function description(): string
    {
        return 'Physical counts submitted for approval, with variance and the adjustment outcome.';
    }

    public function filterKeys(): array
    {
        return ['period', 'category_id', 'item_id', 'status'];
    }

    /** @return array<string, string> */
    public static function statusOptions(): array
    {
        return collect(VerificationStatus::cases())
            ->reject(fn ($c) => $c === VerificationStatus::Draft)
            ->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }

    protected function definitions(): array
    {
        return [
            'date' => ['label' => 'Count date', 'expr' => 'v.count_date', 'type' => 'date'],
            'verification' => ['label' => 'Verification', 'expr' => 'v.code', 'searchable' => true],
            'status' => ['label' => 'Status', 'expr' => 'v.status'],
            'item' => ['label' => 'Item', 'expr' => "CONCAT(i.code, ' – ', i.name)", 'searchable' => true],
            'category' => ['label' => 'Category', 'expr' => 'c.name'],
            'system_quantity' => ['label' => 'System qty', 'expr' => 'l.system_quantity', 'type' => 'qty'],
            'counted_quantity' => ['label' => 'Counted', 'expr' => 'l.counted_quantity', 'type' => 'qty'],
            'variance' => ['label' => 'Variance', 'expr' => 'l.variance', 'type' => 'qty'],
            'reason' => ['label' => 'Reason', 'expr' => "COALESCE(l.reason, '')", 'searchable' => true, 'sortable' => false],
            'adjustment_value' => ['label' => 'Adjustment value', 'expr' => 'l.adjustment_value', 'type' => 'money', 'admin' => true],
        ];
    }

    protected function base(): Builder
    {
        return DB::table('stock_verification_lines as l')
            ->join('stock_verifications as v', 'v.id', '=', 'l.stock_verification_id')
            ->join('items as i', 'i.id', '=', 'l.item_id')
            ->join('categories as c', 'c.id', '=', 'i.category_id')
            ->where('v.status', '!=', VerificationStatus::Draft->value);
    }

    protected function applyFilters(Builder $query, array $filters): void
    {
        $this->period($query, 'v.count_date', $filters);
        $query->when($filters['category_id'] ?? null, fn ($q, $v) => $q->where('i.category_id', $v))
            ->when($filters['item_id'] ?? null, fn ($q, $v) => $q->where('l.item_id', $v))
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('v.status', $v));
    }

    protected function defaultOrder(): string
    {
        return 'v.count_date DESC, l.id DESC';
    }
}
