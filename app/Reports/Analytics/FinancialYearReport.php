<?php

namespace App\Reports\Analytics;

use App\Models\User;
use App\Services\Analytics\AnalyticsFilters;
use App\Services\Analytics\ConsumptionAnalytics;
use App\Services\Analytics\InwardAnalytics;
use App\Services\Analytics\StockAnalytics;
use App\Support\FinancialYear;
use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;

/** Financial Year Comparison: the current year against earlier years. Admin sees value; others quantity in one UOM. */
class FinancialYearReport extends AnalyticsReport
{
    public function key(): string
    {
        return 'financial-year';
    }

    public function title(): string
    {
        return 'Financial Year Comparison';
    }

    public function description(): string
    {
        return 'The current financial year against previous years: annual totals, departments, items and months.';
    }

    public function filterKeys(): array
    {
        return ['compare', 'department', 'machine', 'category', 'item', 'uom'];
    }

    public function defaultCompare(): array
    {
        return [FinancialYear::current(), FinancialYear::current() - 1, FinancialYear::current() - 2];
    }

    /** @return list<int> financial-year start years, oldest first */
    private function years(AnalyticsFilters $f): array
    {
        $years = $f->compare !== [] ? $f->compare : $this->defaultCompare();
        sort($years);

        return array_values(array_unique($years));
    }

    private function forYear(AnalyticsFilters $f, int $fy): AnalyticsFilters
    {
        return $f->withRange(...FinancialYear::range($fy));
    }

    /** @return array{0: string, 1: AnalyticsFilters, 2: string, 3: string, 4: string} key, filters, series label, noun, suffix */
    private function metric(User $user, AnalyticsFilters $f): array
    {
        if ($user->isAdmin()) {
            return ['net_value', $f, 'currency', '', 'consumption value'];
        }

        [$uomId, $uom] = $this->quantityUom((new ConsumptionAnalytics($user))->uomOptions($f), $f);

        return ['net_qty', $f->withUom($uomId), 'number', $uom ? " — in {$uom}" : '', 'quantity'];
    }

    public function kpis(User $user, AnalyticsFilters $f): array
    {
        $admin = $user->isAdmin();
        $svc = new ConsumptionAnalytics($user);
        $kpis = [];
        $prev = null;

        foreach ($this->years($f) as $fy) {
            $k = $svc->kpis($this->forYear($f, $fy));
            $current = $admin ? (float) $k['net_value'] : (float) $k['vouchers'];
            $note = $admin ? 'Net consumption' : 'Outward vouchers';
            $tone = null;

            if ($prev !== null && $prev > 0) {
                $pct = ($current - $prev) / $prev * 100;
                $note = sprintf('%s%.1f%% vs previous year', $pct >= 0 ? '▲ +' : '▼ ', $pct);
                $tone = $pct > 0 ? 'warning' : 'success';
            }

            $kpis[] = ['label' => FinancialYear::label($fy), 'value' => $admin ? $this->money($current) : $k['vouchers'].' vouchers', 'note' => $note] + ($tone ? ['tone' => $tone] : []);
            $prev = $current;
        }

        return $kpis;
    }

    public function charts(User $user, AnalyticsFilters $f): array
    {
        $admin = $user->isAdmin();
        $svc = new ConsumptionAnalytics($user);
        $years = $this->years($f);
        [$key, $mf, $format, $suffix, $noun] = $this->metric($user, $f);
        $charts = [];

        // Bar: annual totals.
        $inward = new InwardAnalytics($user);
        $stock = new StockAnalytics($user);
        $in = $out = $net = $open = $close = [];
        foreach ($years as $fy) {
            $yf = $this->forYear($f, $fy);
            $c = $svc->kpis($yf);
            $i = $inward->kpis($yf);
            if ($admin) {
                $in[] = (float) $i['value'];
                $out[] = (float) $c['outward_value'];
                $net[] = (float) $c['net_value'];
                $b = $stock->bridge($yf);
                $open[] = (float) $b['opening'] + (float) $b['opening_loaded'];
                $close[] = (float) $b['closing'];
            } else {
                $in[] = $i['vouchers'];
                $out[] = $c['vouchers'];
            }
        }
        $labels = array_map(fn ($y) => FinancialYear::label($y), $years);
        // Receipts and stock balances belong to the store, not to a department or machine: when the view is narrowed to
        // one, only what that department or machine consumed is shown, so no figure is passed off as filtered when it is not.
        $byDepartment = $f->departmentId !== null || ($f->machine !== null && $f->machine !== '');
        if ($byDepartment) {
            $charts[] = $this->chart('annual', 'Annual Issues',
                $admin ? 'Value issued per financial year to the selected department or machine. Receipts and stock balances are store-wide and not shown for this selection.' : 'Outward vouchers per financial year for the selected department or machine',
                'bar', $labels, [['label' => $admin ? 'Issued (Outward) value' : 'Outward vouchers', 'data' => $out, 'color' => 2]], ['format' => $admin ? 'currency' : 'number']);
        } else {
            $charts[] = $this->chart('annual', 'Annual Inward and Outward Trend',
                $admin ? 'Opening stock, value received, issued to departments and closing stock per financial year. Outward can exceed inward when it draws on opening stock.' : 'Posted vouchers per financial year',
                'bar', $labels, $admin ? [
                    ['label' => 'Opening stock', 'data' => $open, 'color' => 8],
                    ['label' => 'Inward value', 'data' => $in, 'color' => 3],
                    ['label' => 'Issued (Outward) value', 'data' => $out, 'color' => 2],
                    ['label' => 'Closing stock', 'data' => $close, 'color' => 4],
                ] : [
                    ['label' => 'Inward vouchers', 'data' => $in, 'color' => 3],
                    ['label' => 'Outward vouchers', 'data' => $out, 'color' => 2],
                ], ['format' => $admin ? 'currency' : 'number']);
        }

        // Bar: departments by year.
        if (! $f->departmentId) {
            $series = [];
            foreach ($years as $fy) {
                $series[$fy] = $svc->grouped('department', $this->forYear($mf, $fy))->keyBy('label');
            }
            $names = collect($series)->flatMap(fn ($rows) => $rows->map(fn ($r, $n) => [$n, (float) $r[$key]]))->groupBy(0)->map(fn ($g) => $g->sum(1))
                ->filter(fn ($v) => $v != 0.0)->sortDesc()->keys()->values();
            $charts[] = $this->chart('departments', 'Department-wise Consumption by Financial Year', "Net {$noun}{$suffix}", 'bar', $names->all(),
                collect($years)->map(fn ($fy, $i) => ['label' => FinancialYear::label($fy), 'data' => $names->map(fn ($n) => (float) ($series[$fy][$n][$key] ?? 0))->all(), 'color' => $i + 1])->all(),
                ['format' => $format]);

            // Pie: latest year's department share.
            $latest = $series[end($years)] ?? collect();
            $share = $latest->filter(fn ($r) => (float) $r[$key] > 0)->sortByDesc(fn ($r) => (float) $r[$key])->values();
            $top = $share->take(6);
            $shareLabels = $top->pluck('label')->all();
            $shareData = $top->map(fn ($r) => (float) $r[$key])->all();
            if ($share->count() > 6) {
                $shareLabels[] = 'All others';
                $shareData[] = (float) $share->slice(6)->sum(fn ($r) => (float) $r[$key]);
            }
            $charts[] = $this->chart('department-share', 'Department Share, '.FinancialYear::label(end($years)), "Share of net {$noun}{$suffix}", 'pie', $shareLabels, [['label' => ucfirst($noun), 'data' => $shareData]], ['format' => $format]);
        }

        // Line: same financial-year month across years.
        $start = FinancialYear::startMonth();
        $datasets = [];
        foreach ($years as $i => $fy) {
            $slots = array_fill(0, 12, 0.0);
            foreach ($svc->grouped('month', $this->forYear($mf, $fy)) as $r) {
                $slots[((int) substr($r['key'], 5, 2) - $start + 12) % 12] += (float) $r[$key];
            }
            // Months that have not started yet stay empty rather than drawing a misleading zero.
            foreach (array_keys($slots) as $k) {
                if (Carbon::create($fy, $start, 1)->addMonths($k)->isFuture()) {
                    $slots[$k] = null;
                }
            }
            $datasets[] = ['label' => FinancialYear::label($fy), 'data' => $slots, 'color' => $i + 1];
        }
        $charts[] = $this->chart('monthly', 'Monthly Consumption Comparison', "Same financial-year month across years, net {$noun}{$suffix}", 'line',
            array_map(fn ($k) => date('M', mktime(0, 0, 0, (($start - 1 + $k) % 12) + 1, 1)), range(0, 11)), $datasets, ['format' => $format]);

        // Bar: items by year.
        if (! $f->itemId) {
            $series = [];
            foreach ($years as $fy) {
                $series[$fy] = $svc->grouped('item', $this->forYear($mf, $fy))->keyBy('label');
            }
            $names = collect($series)->flatMap(fn ($rows) => $rows->map(fn ($r, $n) => [$n, (float) $r[$key]]))->groupBy(0)->map(fn ($g) => $g->sum(1))
                ->filter(fn ($v) => $v != 0.0)->sortDesc()->take(10)->keys()->values();
            $charts[] = $this->chart('items', 'Item-wise Consumption by Financial Year', "Top 10 items across the compared years{$suffix}", 'bar', $names->all(),
                collect($years)->map(fn ($fy, $i) => ['label' => FinancialYear::label($fy), 'data' => $names->map(fn ($n) => (float) ($series[$fy][$n][$key] ?? 0))->all(), 'color' => $i + 1])->all(),
                ['format' => $format, 'horizontal' => true]);
        }

        return $charts;
    }

    public function tableTitle(User $user): string
    {
        return 'Department comparison across financial years';
    }

    public function tableColumns(User $user, AnalyticsFilters $f): array
    {
        $admin = $user->isAdmin();
        $cols = [['key' => 'department', 'label' => 'Department', 'type' => 'text', 'sortable' => true]];
        foreach ($this->years($f) as $fy) {
            $cols[] = ['key' => "fy_{$fy}", 'label' => FinancialYear::label($fy), 'type' => $admin ? 'money' : 'qty', 'sortable' => true];
        }
        $cols[] = ['key' => 'change', 'label' => 'Latest vs previous', 'type' => 'percent', 'sortable' => true];

        return $cols;
    }

    public function tablePage(User $user, AnalyticsFilters $f, ?string $search, ?string $sort, string $dir, int $page, int $perPage): LengthAwarePaginator
    {
        $svc = new ConsumptionAnalytics($user);
        $years = $this->years($f);
        [$key, $base] = $this->metric($user, $f);

        $grid = [];
        foreach ($years as $fy) {
            foreach ($svc->grouped('department', $this->forYear($base, $fy)) as $r) {
                $grid[$r['label']]["fy_{$fy}"] = (float) $r[$key];
            }
        }

        $rows = [];
        foreach ($grid as $dept => $vals) {
            $row = ['department' => $dept];
            foreach ($years as $fy) {
                $row["fy_{$fy}"] = $vals["fy_{$fy}"] ?? 0.0;
            }
            $n = count($years);
            $last = $row['fy_'.$years[$n - 1]];
            $before = $n > 1 ? $row['fy_'.$years[$n - 2]] : 0.0;
            $row['change'] = $n > 1 && $before > 0 ? round(($last - $before) / $before * 100, 1) : null;
            $rows[] = $row;
        }

        if ($search !== null && trim($search) !== '') {
            $rows = array_values(array_filter($rows, fn ($r) => stripos($r['department'], trim($search)) !== false));
        }

        $allowed = array_column($this->tableColumns($user, $f), 'key');
        $column = in_array($sort, $allowed, true) ? $sort : 'fy_'.end($years);
        $factor = strtolower($dir) === 'asc' ? 1 : -1;
        usort($rows, fn ($a, $b) => ($column === 'department' ? strcasecmp($a[$column], $b[$column]) : (($a[$column] ?? -INF) <=> ($b[$column] ?? -INF))) * $factor);

        return $this->paginateArray($rows, $page, $perPage);
    }
}
