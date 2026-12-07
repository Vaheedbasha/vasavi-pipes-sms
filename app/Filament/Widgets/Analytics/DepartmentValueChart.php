<?php

namespace App\Filament\Widgets\Analytics;

use App\Services\Analytics\AnalyticsFilters;
use App\Support\ChartPalette;
use App\Support\FinancialYear;
use Filament\Support\RawJs;
use Illuminate\Support\Facades\Auth;

/** Mandatory chart: net consumption value per Department, highest to lowest, optionally one series per compared FY. */
class DepartmentValueChart extends AnalyticsChart
{
    protected ?string $heading = 'Department-wise Material Consumption Value Analysis';

    protected ?string $description = 'Net consumption value (Outward less accepted returns) by Department, highest first';

    protected int|string|array $columnSpan = 'full';

    protected ?string $maxHeight = '380px';

    public static function canView(): bool
    {
        return Auth::user()?->isAdmin() ?? false;
    }

    /** Hidden when the filters already narrow this chart's dimension to a single value. */
    public static function relevantFor(AnalyticsFilters $f): bool
    {
        return ! $f->departmentId;
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        $f = $this->filters();
        $svc = $this->analytics();

        $periods = $f->compare !== []
            ? collect($f->compare)->map(fn (int $fy) => ['label' => FinancialYear::label($fy), 'f' => $f->withRange(...FinancialYear::range($fy))])->all()
            : [['label' => 'Net consumption', 'f' => $f]];

        $series = [];
        foreach ($periods as $p) {
            $series[] = ['label' => $p['label'], 'rows' => $svc->grouped('department', $p['f'])->keyBy('label'), 'qty' => $svc->departmentQuantityText($p['f'])];
        }

        // Departments ordered by total consumption across the shown periods, highest first.
        $labels = collect($series)->flatMap(fn ($s) => $s['rows']->map(fn ($r, $name) => [$name, (float) $r['net_value']]))
            ->groupBy(0)->map(fn ($g) => $g->sum(1))->sortDesc()->keys()->values();

        if ($labels->isEmpty()) {
            return $this->emptyChart();
        }

        $datasets = [];
        foreach ($series as $i => $s) {
            $multi = count($series) > 1;
            $datasets[] = [
                'label' => $s['label'],
                'data' => $labels->map(fn ($n) => (float) ($s['rows'][$n]['net_value'] ?? 0))->all(),
                'extra' => $labels->map(fn ($n) => 'Quantity: '.($s['qty'][$n] ?? '—'))->all(),
                'backgroundColor' => $multi ? ChartPalette::series($i) : ChartPalette::many($labels),
                'borderRadius' => 4,
            ];
        }

        return ['datasets' => $datasets, 'labels' => $labels->all()];
    }

    protected function getOptions(): RawJs
    {
        return $this->axisOptions(['xTitle' => 'Department', 'yTitle' => 'Total consumption value (₹)', 'currency' => true, 'legend' => $this->filters()->compare !== []]);
    }
}
