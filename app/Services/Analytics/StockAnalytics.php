<?php

namespace App\Services\Analytics;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Current-stock analytics from the ledger-maintained balances. Valuation (stock_value / WAC) is read for
 * Admin only; for others the value column is a constant 0 in SQL. Quantities are never summed across UOMs.
 */
class StockAnalytics
{
    public function __construct(private readonly User $user) {}

    public function seesMoney(): bool
    {
        return $this->user->canSeeMoney();
    }

    private function items(AnalyticsFilters $f): Builder
    {
        return DB::table('items as i')
            ->join('categories as c', 'c.id', '=', 'i.category_id')
            ->join('uoms as u', 'u.id', '=', 'i.uom_id')
            ->leftJoin('item_balances as b', 'b.item_id', '=', 'i.id')
            ->where('i.status', 'approved')
            ->where('i.is_active', true)
            ->when($f->categoryId, fn ($q, $v) => $q->where('i.category_id', $v))
            ->when($f->itemId, fn ($q, $v) => $q->where('i.id', $v))
            ->when($f->uomId, fn ($q, $v) => $q->where('i.uom_id', $v));
    }

    private function value(): string
    {
        return $this->seesMoney() ? 'COALESCE(b.stock_value, 0)' : '0';
    }

    /** @return array{items: int, low: int, out: int, stock_value?: string} */
    public function kpis(AnalyticsFilters $f): array
    {
        $r = $this->items($f)->selectRaw(
            'COUNT(*) AS n, '
            .'SUM(CASE WHEN i.min_stock > 0 AND COALESCE(b.quantity, 0) <= i.min_stock THEN 1 ELSE 0 END) AS low, '
            .'SUM(CASE WHEN i.min_stock > 0 AND COALESCE(b.quantity, 0) <= 0 THEN 1 ELSE 0 END) AS out_of_stock, '
            .'SUM('.$this->value().') AS v'
        )->first();

        $out = ['items' => (int) $r->n, 'low' => (int) $r->low, 'out' => (int) $r->out_of_stock];
        if ($this->seesMoney()) {
            $out['stock_value'] = bcadd((string) $r->v, '0', 2);
        }

        return $out;
    }

    /** Healthy / low / out-of-stock item counts. @return array{healthy: int, low: int, out: int} */
    public function distribution(AnalyticsFilters $f): array
    {
        $k = $this->kpis($f);

        return ['healthy' => max(0, $k['items'] - $k['low']), 'low' => max(0, $k['low'] - $k['out']), 'out' => $k['out']];
    }

    /** @return Collection<int, array{label: string, items: int, value?: string}> */
    public function byCategory(AnalyticsFilters $f): Collection
    {
        $rows = $this->items($f)->selectRaw('c.name AS label, COUNT(*) AS n, SUM('.$this->value().') AS v')
            ->groupBy('c.name')->orderByRaw($this->seesMoney() ? 'SUM(COALESCE(b.stock_value, 0)) DESC' : 'COUNT(*) DESC')->get();

        return $rows->map(fn ($r) => ['label' => $r->label, 'items' => (int) $r->n] + ($this->seesMoney() ? ['value' => bcadd((string) $r->v, '0', 2)] : []));
    }

    /**
     * Top items: by stock value (Admin) or by quantity within the filtered UOM (everyone else).
     *
     * @return Collection<int, array{label: string, uom: string, quantity: string, value?: string}>
     */
    public function topItems(AnalyticsFilters $f, ?int $limit = null): Collection
    {
        $q = $this->items($f)->selectRaw("CONCAT(i.code, ' – ', i.name) AS label, u.name AS uom, COALESCE(b.quantity, 0) AS qty, ".$this->value().' AS v')
            ->orderByRaw($this->seesMoney() ? 'v DESC' : 'qty DESC');
        if ($limit) {
            $q->limit($limit);
        }

        return $q->get()->map(fn ($r) => ['label' => $r->label, 'uom' => $r->uom, 'quantity' => bcadd((string) $r->qty, '0', 2)] + ($this->seesMoney() ? ['value' => bcadd((string) $r->v, '0', 2)] : []));
    }

    /** Items at or below minimum, most urgent first. Percentage is unit-less so items with different UOMs compare fairly. @return Collection<int, array<string, mixed>> */
    public function lowStock(AnalyticsFilters $f, ?int $limit = null): Collection
    {
        $q = $this->items($f)->whereRaw('i.min_stock > 0 AND COALESCE(b.quantity, 0) <= i.min_stock')
            ->selectRaw("CONCAT(i.code, ' – ', i.name) AS label, u.name AS uom, COALESCE(b.quantity, 0) AS qty, i.min_stock AS min, ROUND(COALESCE(b.quantity, 0) / i.min_stock * 100, 1) AS pct")
            ->orderByRaw('pct ASC, i.name ASC');
        if ($limit) {
            $q->limit($limit);
        }

        return $q->get()
            ->map(fn ($r) => ['label' => $r->label, 'uom' => $r->uom, 'quantity' => bcadd((string) $r->qty, '0', 2), 'minimum' => bcadd((string) $r->min, '0', 2), 'pct' => (float) $r->pct]);
    }

    /** UOMs of the active items in scope, most items first. @return array<int, string> */
    public function uomOptions(AnalyticsFilters $f): array
    {
        return $this->items($f->withUom(null))->selectRaw('u.id AS id, u.name AS name, COUNT(*) AS n')->groupBy('u.id', 'u.name')
            ->orderByDesc('n')->orderBy('u.name')->pluck('name', 'id')->all();
    }

    /**
     * Month-end stock value from the ledger (cumulative value_change). Admin only.
     *
     * @return Collection<int, array{month: string, value: string}>
     */
    public function valuationTrend(AnalyticsFilters $f, int $defaultMonths = 12): Collection
    {
        if (! $this->seesMoney()) {
            return collect();
        }

        [$from, $to] = $f->dateRange();
        $to = min($to ?? now()->toDateString(), now()->toDateString()); // a financial year still running ends today, not in March
        $from ??= now()->startOfMonth()->subMonths($defaultMonths - 1)->toDateString();

        $scope = fn () => DB::table('stock_movements as sm')->join('items as i', 'i.id', '=', 'sm.item_id')
            ->when($f->categoryId, fn ($q, $v) => $q->where('i.category_id', $v))
            ->when($f->itemId, fn ($q, $v) => $q->where('sm.item_id', $v));

        $opening = (string) ($scope()->where('sm.transaction_date', '<', $from)->sum('sm.value_change') ?? 0);
        $monthly = $scope()->whereBetween('sm.transaction_date', [$from, $to])
            ->selectRaw("DATE_FORMAT(sm.transaction_date, '%Y-%m') AS m, SUM(sm.value_change) AS v")->groupBy('m')->orderBy('m')->pluck('v', 'm');

        $out = collect();
        $running = $opening;
        for ($d = CarbonImmutable::parse($from)->startOfMonth(); $d <= CarbonImmutable::parse($to); $d = $d->addMonth()) {
            $running = bcadd($running, (string) ($monthly[$d->format('Y-m')] ?? 0), 6);
            $out->push(['month' => $d->format('Y-m'), 'value' => bcadd($running, '0', 2)]);
        }

        return $out;
    }

    /**
     * Store-level value bridge for the period (Admin only): opening value, then each kind of movement, then closing.
     * Category / item filters apply; department / machine do not (stock is not held per department).
     *
     * @return array<string, string>
     */
    public function bridge(AnalyticsFilters $f): array
    {
        if (! $this->seesMoney()) {
            return [];
        }

        [$from, $to] = $f->dateRange();
        $scope = fn () => DB::table('stock_movements as sm')->join('items as i', 'i.id', '=', 'sm.item_id')
            ->when($f->categoryId, fn ($q, $v) => $q->where('i.category_id', $v))
            ->when($f->itemId, fn ($q, $v) => $q->where('sm.item_id', $v));

        $opening = $from ? (string) ($scope()->where('sm.transaction_date', '<', $from)->sum('sm.value_change') ?? 0) : '0';
        $in = $scope()
            ->when($from, fn ($q, $v) => $q->where('sm.transaction_date', '>=', $v))
            ->when($to, fn ($q, $v) => $q->where('sm.transaction_date', '<=', $v))
            ->selectRaw('sm.movement_type AS t, SUM(sm.value_change) AS v')->groupBy('t')->pluck('v', 't');

        // Exact (6-decimal) arithmetic, rounded to paise only for display, so the closing value always equals the ledger.
        $get = fn (string ...$types) => array_reduce($types, fn ($c, $k) => bcadd($c, (string) ($in[$k] ?? 0), 6), '0');
        $exact = [
            'opening_loaded' => $get('opening_stock'),
            'inward' => $get('inward'),
            'outward' => $get('outward'),
            // Corrections posted as Admin reversals.
            'adjustments' => $get('reversal'),
        ];
        $closing = bcadd($opening, array_reduce($exact, fn ($c, $v) => bcadd($c, $v, 6), '0'), 6);
        $paise = fn (string $v) => number_format((float) $v, 2, '.', '');

        return ['opening' => $paise($opening)] + array_map($paise, $exact) + ['closing' => $paise($closing)];
    }

    /**
     * Month-end history of ONE item (needs the item filter): quantity on hand, weighted-average cost per unit and the
     * rate actually paid on inward receipts. Cost and rate are null for non-Admins.
     *
     * @return array<int, array{month: string, qty: ?string, cost: ?string, rate: ?string}>
     */
    public function itemTrend(AnalyticsFilters $f, int $maxMonths = 36): array
    {
        if (! $f->itemId) {
            return [];
        }

        [$from, $to] = $f->dateRange();
        $to ??= now()->toDateString();

        $moves = DB::table('stock_movements')->where('item_id', $f->itemId)->where('transaction_date', '<=', $to)
            ->orderBy('transaction_date')->orderBy('id')
            ->get(['transaction_date', 'movement_type', 'quantity_in', 'value_change', 'balance_after', 'value_after']);
        if ($moves->isEmpty()) {
            return [];
        }

        $start = CarbonImmutable::parse($from ?? $moves->first()->transaction_date)->startOfMonth();
        $end = CarbonImmutable::parse($to)->startOfMonth();
        if ($start->diffInMonths($end) >= $maxMonths) {
            $start = $end->subMonths($maxMonths - 1);
        }

        $out = [];
        $i = 0;
        $last = null;
        $n = $moves->count();
        for ($m = $start; $m <= $end; $m = $m->addMonth()) {
            $monthEnd = min($m->endOfMonth()->toDateString(), $to);
            $inQty = '0';
            $inVal = '0';
            while ($i < $n && $moves[$i]->transaction_date <= $monthEnd) {
                $row = $moves[$i];
                $last = $row;
                if ($row->movement_type === 'inward' && $row->transaction_date >= $m->toDateString()) {
                    $inQty = bcadd($inQty, (string) $row->quantity_in, 2);
                    $inVal = bcadd($inVal, (string) $row->value_change, 2);
                }
                $i++;
            }
            $qty = $last ? (string) $last->balance_after : null;
            $out[] = [
                'month' => $m->format('Y-m'),
                'qty' => $qty,
                'cost' => ($this->seesMoney() && $last && bccomp((string) $last->balance_after, '0', 2) > 0) ? bcdiv((string) $last->value_after, (string) $last->balance_after, 4) : null,
                'rate' => ($this->seesMoney() && bccomp($inQty, '0', 2) > 0) ? bcdiv($inVal, $inQty, 4) : null,
            ];
        }

        return $out;
    }
}
