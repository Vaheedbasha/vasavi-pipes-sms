<?php

namespace App\Reports\Analytics;

use App\Models\User;
use App\Reports\Report;
use App\Reports\ReportRegistry;
use App\Services\Analytics\AnalyticsFilters;
use App\Services\Analytics\ConsumptionAnalytics;
use App\Services\Analytics\InwardAnalytics;
use App\Services\Analytics\StockAnalytics;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;

/** Stock Analysis: current stock position, reorder risk and how stock has moved. Admin sees value; others see quantity. */
class StockAnalysisReport extends AnalyticsReport
{
    public function key(): string
    {
        return 'stock';
    }

    public function title(): string
    {
        return 'Stock Analysis';
    }

    public function description(): string
    {
        return 'What is in stock, what is running low, and how stock has moved.';
    }

    public function filterKeys(): array
    {
        return ['fy', 'from', 'to', 'category', 'item', 'uom'];
    }

    public function kpis(User $user, AnalyticsFilters $f): array
    {
        $k = (new StockAnalytics($user))->kpis($f);
        $out = [];
        if ($user->canSeeMoney()) {
            $out[] = ['label' => 'Current stock value', 'value' => $this->money($k['stock_value']), 'note' => 'Today, at weighted average cost'];
        }

        return array_merge($out, [
            ['label' => 'Active items', 'value' => (string) $k['items'], 'note' => 'Approved and active'],
            ['label' => 'Low stock', 'value' => (string) $k['low'], 'note' => 'At or below minimum', 'tone' => $k['low'] > 0 ? 'warning' : 'success'],
            ['label' => 'Out of stock', 'value' => (string) $k['out'], 'note' => 'Items with a minimum and zero stock', 'tone' => $k['out'] > 0 ? 'danger' : 'success'],
        ]);
    }

    public function charts(User $user, AnalyticsFilters $f): array
    {
        $admin = $user->canSeeMoney();
        $stock = new StockAnalytics($user);
        $inward = new InwardAnalytics($user);
        $consumption = new ConsumptionAnalytics($user);
        [$uomId, $uom] = $this->quantityUom($stock->uomOptions($f), $f);
        $quantityFilters = $f->withUom($uomId);
        $charts = [];

        // Pie: stock health. Every role.
        $d = $stock->distribution($f);
        $charts[] = $this->chart('status', 'Items by Stock Status', 'Active items that are healthy, low (at or below minimum) or out of stock', 'doughnut',
            ['Healthy', 'Low', 'Out of stock'], [['label' => 'Items', 'data' => [$d['healthy'], $d['low'], $d['out']]]], ['colors' => ['success', 'warning', 'danger']]);

        // Pie: category share (value for Admin, item count otherwise).
        if (! $f->categoryId && ! $f->itemId) {
            $rows = $stock->byCategory($f)->filter(fn ($r) => $admin ? (float) $r['value'] > 0 : $r['items'] > 0);
            $charts[] = $this->chart('category', $admin ? 'Category-wise Stock Valuation' : 'Items by Category',
                $admin ? 'Share of current stock value' : 'Number of active items per category', 'pie',
                $rows->pluck('label')->all(), [['label' => $admin ? 'Stock value' : 'Items', 'data' => $rows->map(fn ($r) => $admin ? (float) $r['value'] : $r['items'])->all()]],
                ['format' => $admin ? 'currency' : 'number']);
        }

        // Bars: every item with stock, and the reorder risk.
        if (! $f->itemId) {
            $top = $stock->topItems($admin ? $f : $quantityFilters)->filter(fn ($r) => (float) ($admin ? $r['value'] : $r['quantity']) > 0)->values();
            $charts[] = $this->chart('top-items', $admin ? 'Stock Value by Item' : 'Stock Quantity by Item',
                $admin ? 'Current stock value of every item with stock' : "Quantity on hand of every item with stock, in {$uom}", 'bar',
                $top->pluck('label')->all(),
                [['label' => $admin ? 'Stock value' : 'Quantity', 'data' => $top->map(fn ($r) => (float) ($admin ? $r['value'] : $r['quantity']))->all(), 'extra' => $top->map(fn ($r) => 'On hand: '.$r['quantity'].' '.$r['uom'])->all()]],
                ['format' => $admin ? 'currency' : 'number', 'horizontal' => true]);

            $low = $stock->lowStock($f);
            $charts[] = $this->chart('reorder', 'Reorder Analysis: Low-stock Items', 'Stock as % of the item minimum (100% = at minimum); most urgent first', 'bar',
                $low->map(fn ($r) => $r['label'].($r['pct'] <= 0 ? ' (out of stock)' : ''))->all(),
                [['label' => '% of minimum', 'data' => $low->pluck('pct')->all(), 'colors' => $low->map(fn ($r) => $r['pct'] <= 0 ? 'danger' : 'warning')->all(),
                    'extra' => $low->map(fn ($r) => 'Stock '.$r['quantity'].' '.$r['uom'].' · Minimum '.$r['minimum'].' '.$r['uom'])->all()]],
                ['format' => 'percent', 'horizontal' => true, 'keepZero' => true, 'single' => true]);
        }

        // Lines: received vs issued each month (quantity in one UOM), and for Admin the stock value over time.
        $in = $inward->grouped('month', $quantityFilters)->keyBy('key');
        $out = $consumption->grouped('month', $quantityFilters)->keyBy('key');
        $months = $this->monthSpan($in, $out);
        $charts[] = $this->chart('movement', 'Received and Issued by Month', 'Posted Inward and Outward quantity per month'.($uom ? " — in {$uom}" : ''), 'line',
            array_map(fn (CarbonImmutable $m) => $m->format('M Y'), $months), [
                ['label' => 'Received (Inward)', 'data' => array_map(fn ($m) => (float) ($in[$m->format('Y-m')]['quantity'] ?? 0), $months), 'color' => 3],
                ['label' => 'Issued (Outward)', 'data' => array_map(fn ($m) => (float) ($out[$m->format('Y-m')]['net_qty'] ?? 0), $months), 'color' => 2],
            ]);

        if ($admin) {
            $trend = $stock->valuationTrend($f);
            $charts[] = $this->chart('valuation', 'Stock Valuation Trend', 'Month-end stock value from the ledger (all posted movements)', 'line',
                $trend->map(fn ($r) => CarbonImmutable::createFromFormat('!Y-m', $r['month'])->format('M Y'))->all(),
                [['label' => 'Stock value', 'data' => $trend->map(fn ($r) => (float) $r['value'])->all(), 'color' => 1]], ['format' => 'currency']);
        }

        // One item selected: its own history.
        if ($f->itemId) {
            $history = collect($stock->itemTrend($f));
            $labels = $history->map(fn ($r) => CarbonImmutable::createFromFormat('!Y-m', $r['month'])->format('M Y'))->all();
            $charts[] = $this->chart('item-level', 'Stock Level Over Time', 'Month-end quantity on hand', 'line', $labels,
                [['label' => 'Month-end stock', 'data' => $history->pluck('qty')->all(), 'color' => 1]]);
            if ($admin) {
                $charts[] = $this->chart('item-cost', 'Average Cost per Unit Over Time', 'Weighted average cost at each month end', 'line', $labels,
                    [['label' => 'Weighted average cost', 'data' => $history->pluck('cost')->all(), 'color' => 3]], ['format' => 'currency']);
            }
        }

        return $charts;
    }

    public function tableTitle(User $user): string
    {
        return 'Current stock by item';
    }

    public function tableLinks(): array
    {
        return array_map(fn (array $l) => $l[0], $this->report()->links());
    }

    private function report(): Report
    {
        return ReportRegistry::find('current-stock') ?? abort(404);
    }

    public function tableColumns(User $user, AnalyticsFilters $f): array
    {
        return $this->columnList($this->report()->columns($user));
    }

    public function tablePage(User $user, AnalyticsFilters $f, ?string $search, ?string $sort, string $dir, int $page, int $perPage): LengthAwarePaginator
    {
        return $this->report()->paginate($user, ['category_id' => $f->categoryId, 'item_id' => $f->itemId, 'uom_id' => $f->uomId], $search, $sort, $dir, $page, $perPage);
    }
}
