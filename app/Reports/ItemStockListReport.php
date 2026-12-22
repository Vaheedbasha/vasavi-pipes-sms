<?php

namespace App\Reports;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Export of the Item Details list: one row per item with its stock against the minimum. Price and value are Admin-only
 * columns (never selected for a Stores Operator). The serial number follows the list's alphabetical order.
 */
class ItemStockListReport extends Report
{
    /** The user whose Item Details list is being exported: the file holds the same items that user sees on screen. */
    public function __construct(private readonly User $viewer) {}

    public function key(): string
    {
        return 'item-stock-list';
    }

    public function title(): string
    {
        return 'Item Stock List';
    }

    public function description(): string
    {
        return 'Every item with its category, unit, quantity in stock, minimum stock and, for Admin, price and value.';
    }

    public function filterKeys(): array
    {
        return ['category_id', 'supplier_id', 'low_stock'];
    }

    protected function definitions(): array
    {
        return [
            'sl_no' => ['label' => 'Sl. No', 'expr' => 'ROW_NUMBER() OVER (ORDER BY i.name ASC, i.id ASC)', 'sortable' => false],
            'name' => ['label' => 'Item name', 'expr' => 'i.name', 'searchable' => true],
            'code' => ['label' => 'Item code', 'expr' => 'i.code', 'searchable' => true],
            'category' => ['label' => 'Category', 'expr' => 'c.name', 'searchable' => true],
            'price' => ['label' => 'Price per item', 'expr' => 'COALESCE(b.wac, 0)', 'type' => 'money', 'admin' => true],
            'uom' => ['label' => 'UOM', 'expr' => 'u.name'],
            'quantity' => ['label' => 'Qty', 'expr' => 'COALESCE(b.quantity, 0)', 'type' => 'qty'],
            'value' => ['label' => 'Value', 'expr' => 'COALESCE(b.stock_value, 0)', 'type' => 'money', 'admin' => true],
            'min_stock' => ['label' => 'Min stock', 'expr' => 'i.min_stock', 'type' => 'qty'],
            'value_tag' => ['label' => 'Value tag', 'expr' => "CASE i.value_tag WHEN 'high' THEN 'High value' WHEN 'medium' THEN 'Medium value' WHEN 'low' THEN 'Low value' ELSE '' END"],
        ];
    }

    protected function base(): Builder
    {
        return DB::table('items as i')
            ->join('categories as c', 'c.id', '=', 'i.category_id')
            ->join('uoms as u', 'u.id', '=', 'i.uom_id')
            ->leftJoin('item_balances as b', 'b.item_id', '=', 'i.id')
            ->when(! $this->viewer->isAdmin(), fn (Builder $q) => $q->where(fn (Builder $w) => $w->where('i.status', 'approved')->orWhere('i.created_by', $this->viewer->getKey())));
    }

    protected function applyFilters(Builder $query, array $filters): void
    {
        $query->when($filters['category_id'] ?? null, fn ($q, $v) => $q->where('i.category_id', $v))
            ->when($filters['supplier_id'] ?? null, fn ($q, $v) => $q->whereIn('i.id', DB::table('inward_lines as l')
                ->join('inward_transactions as t', 't.id', '=', 'l.inward_transaction_id')
                ->where('t.status', 'posted')->where('t.supplier_id', $v)->select('l.item_id')))
            ->when($filters['low_stock'] ?? false, fn ($q) => $q->whereRaw('i.min_stock > 0 AND COALESCE(b.quantity, 0) <= i.min_stock'));
    }

    protected function defaultOrder(): string
    {
        return 'i.name ASC, i.id ASC';
    }
}
