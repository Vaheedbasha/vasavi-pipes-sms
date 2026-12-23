<?php

namespace App\Reports\Analytics;

use App\Models\User;
use App\Reports\Report;
use App\Reports\ReportRegistry;
use App\Services\Analytics\AnalyticsFilters;
use App\Services\Analytics\InwardAnalytics;
use App\Services\Analytics\StockAnalytics;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;

/** Inward Analysis: what was received, from whom, and (Admin) at what value and rate. */
class InwardAnalysisReport extends AnalyticsReport
{
    public function key(): string
    {
        return 'inward';
    }

    public function title(): string
    {
        return 'Inward Analysis';
    }

    public function description(): string
    {
        return 'Material received from suppliers: by month, supplier, item and category.';
    }

    public function filterKeys(): array
    {
        return ['fy', 'from', 'to', 'supplier', 'category', 'item', 'uom'];
    }

    public function kpis(User $user, AnalyticsFilters $f): array
    {
        $k = (new InwardAnalytics($user))->kpis($f);
        $out = [];
        if ($user->canSeeMoney()) {
            $out[] = ['label' => 'Value received', 'value' => $this->money($k['value']), 'note' => 'Posted inward in the period'];
        }

        return array_merge($out, [
            ['label' => 'Inward vouchers', 'value' => (string) $k['vouchers'], 'note' => 'Posted'],
            ['label' => 'Suppliers', 'value' => (string) $k['suppliers'], 'note' => 'Supplied in the period'],
            ['label' => 'Items received', 'value' => (string) $k['items'], 'note' => 'Distinct items'],
        ]);
    }

    public function charts(User $user, AnalyticsFilters $f): array
    {
        $admin = $user->canSeeMoney();
        $svc = new InwardAnalytics($user);
        [$uomId, $uom] = $this->quantityUom($svc->uomOptions($f), $f);
        $mf = $admin ? $f : $f->withUom($uomId);
        $key = $admin ? 'value' : 'quantity';
        $suffix = ! $admin && $uom ? " — in {$uom}" : '';
        $noun = $admin ? 'Value' : 'Quantity';
        $series = $admin ? 'Inward value' : 'Quantity';
        $format = $admin ? 'currency' : 'number';
        $charts = [];

        // Line: month by month.
        $rows = $svc->grouped('month', $mf)->keyBy('key');
        $months = $this->monthSpan($rows);
        $charts[] = $this->chart('monthly', "Monthly Inward {$noun}", 'Posted inward per month'.$suffix, 'line',
            array_map(fn (CarbonImmutable $m) => $m->format('M Y'), $months),
            [['label' => $series, 'data' => array_map(fn ($m) => (float) ($rows[$m->format('Y-m')][$key] ?? 0), $months), 'color' => 3]], ['format' => $format]);

        // Bars: suppliers and items.
        if (! $f->supplierId) {
            $top = $svc->grouped('supplier', $mf)->filter(fn ($r) => (float) $r[$key] != 0.0);
            $charts[] = $this->chart('suppliers', "Supplier-wise Inward {$noun}", 'Every supplier with inward in the period'.$suffix, 'bar', $top->pluck('label')->all(),
                [['label' => $series, 'data' => $top->map(fn ($r) => (float) $r[$key])->all(), 'extra' => $top->map(fn ($r) => $r['vouchers'].' voucher(s)')->all(), 'color' => 3]],
                ['format' => $format, 'horizontal' => true]);
        }
        if (! $f->itemId) {
            $top = $svc->grouped('item', $mf)->filter(fn ($r) => (float) $r[$key] != 0.0);
            $charts[] = $this->chart('items', "Item-wise Inward {$noun}", 'Every item received in the period'.$suffix, 'bar', $top->pluck('label')->all(),
                [['label' => $series, 'data' => $top->map(fn ($r) => (float) $r[$key])->all(), 'extra' => $top->map(fn ($r) => 'Received '.$r['quantity'].' '.$r['uom'])->all(), 'color' => 3]],
                ['format' => $format, 'horizontal' => true]);
        }

        // Pie: category share.
        if (! $f->categoryId && ! $f->itemId) {
            $share = $svc->grouped('category', $mf)->filter(fn ($r) => (float) $r[$key] > 0);
            $charts[] = $this->chart('categories', 'Category-wise Inward', 'Share of inward '.($admin ? 'value' : 'quantity').$suffix, 'pie',
                $share->pluck('label')->all(), [['label' => $series, 'data' => $share->map(fn ($r) => (float) $r[$key])->all()]], ['format' => $format]);
        }

        // Admin, one item: the rate actually paid over time.
        if ($admin && $f->itemId) {
            $history = collect((new StockAnalytics($user))->itemTrend($f));
            $charts[] = $this->chart('rate', 'Purchase Rate Over Time', 'Rate paid per unit on inward receipts, by month', 'line',
                $history->map(fn ($r) => CarbonImmutable::createFromFormat('!Y-m', $r['month'])->format('M Y'))->all(),
                [['label' => 'Purchase rate', 'data' => $history->pluck('rate')->all(), 'color' => 2]], ['format' => 'currency']);
        }

        return $charts;
    }

    public function tableTitle(User $user): string
    {
        return 'Inward lines';
    }

    public function tableLinks(): array
    {
        return array_map(fn (array $l) => $l[0], $this->report()->links());
    }

    private function report(): Report
    {
        return ReportRegistry::find('inward') ?? abort(404);
    }

    public function tableColumns(User $user, AnalyticsFilters $f): array
    {
        return $this->columnList($this->report()->columns($user));
    }

    public function tablePage(User $user, AnalyticsFilters $f, ?string $search, ?string $sort, string $dir, int $page, int $perPage): LengthAwarePaginator
    {
        [$from, $to] = $f->dateRange();

        return $this->report()->paginate($user, ['from' => $from, 'to' => $to, 'category_id' => $f->categoryId, 'item_id' => $f->itemId, 'supplier_id' => $f->supplierId, 'uom_id' => $f->uomId], $search, $sort, $dir, $page, $perPage);
    }
}
