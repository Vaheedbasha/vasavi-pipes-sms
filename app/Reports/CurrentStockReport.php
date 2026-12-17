<?php

namespace App\Reports;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class CurrentStockReport extends Report
{
    public function key(): string
    {
        return 'current-stock';
    }

    public function title(): string
    {
        return 'Current Stock';
    }

    public function description(): string
    {
        return 'On-hand quantity of every approved item against its minimum stock.';
    }

    public function filterKeys(): array
    {
        return ['category_id', 'item_id', 'uom_id', 'low_stock'];
    }

    protected function definitions(): array
    {
        return [
            'code' => ['label' => 'Code', 'expr' => 'i.code', 'searchable' => true],
            'name' => ['label' => 'Item', 'expr' => 'i.name', 'searchable' => true],
            'category' => ['label' => 'Category', 'expr' => 'c.name'],
            'uom' => ['label' => 'UOM', 'expr' => 'u.name'],
            'quantity' => ['label' => 'In stock', 'expr' => 'COALESCE(b.quantity, 0)', 'type' => 'qty'],
            'min_stock' => ['label' => 'Minimum', 'expr' => 'i.min_stock', 'type' => 'qty'],
            'stock_status' => ['label' => 'Status', 'expr' => "CASE WHEN i.min_stock > 0 AND COALESCE(b.quantity, 0) <= 0 THEN 'Out of stock' WHEN i.min_stock > 0 AND COALESCE(b.quantity, 0) <= i.min_stock THEN 'Low' ELSE 'OK' END"],
            'wac' => ['label' => 'Avg cost', 'expr' => 'COALESCE(b.wac, 0)', 'type' => 'money', 'admin' => true],
            'stock_value' => ['label' => 'Stock value', 'expr' => 'COALESCE(b.stock_value, 0)', 'type' => 'money', 'admin' => true],
        ];
    }

    public function links(): array
    {
        return ['code' => ['item', 'i.id'], 'name' => ['item', 'i.id']];
    }

    protected function base(): Builder
    {
        return DB::table('items as i')
            ->join('categories as c', 'c.id', '=', 'i.category_id')
            ->join('uoms as u', 'u.id', '=', 'i.uom_id')
            ->leftJoin('item_balances as b', 'b.item_id', '=', 'i.id')
            ->where('i.status', 'approved')
            ->where('i.is_active', true);
    }

    protected function applyFilters(Builder $query, array $filters): void
    {
        $query->when($filters['category_id'] ?? null, fn ($q, $v) => $q->where('i.category_id', $v))
            ->when($filters['item_id'] ?? null, fn ($q, $v) => $q->where('i.id', $v))
            ->when($filters['uom_id'] ?? null, fn ($q, $v) => $q->where('i.uom_id', $v))
            ->when($filters['low_stock'] ?? false, fn ($q) => $q->whereRaw('i.min_stock > 0 AND COALESCE(b.quantity, 0) <= i.min_stock'));
    }

    protected function defaultOrder(): string
    {
        return 'i.name ASC, i.id ASC';
    }
}
