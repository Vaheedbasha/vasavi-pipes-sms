<?php

namespace App\Filament\Widgets\Analytics;

use App\Services\Analytics\AnalyticsFilters;
use App\Support\FinancialYear;
use Filament\Support\RawJs;

/** Departments on the X axis, one bar series per financial year. */
class FyDepartmentChart extends FyChart
{
    /** Hidden when the filters already narrow this chart's dimension to a single value. */
    public static function relevantFor(AnalyticsFilters $f): bool
    {
        return ! $f->departmentId;
    }

    protected function getType(): string
    {
        return 'bar';
    }

    public function getHeading(): string
    {
        return 'Department-wise Consumption by Financial Year';
    }

    public function getDescription(): ?string
    {
        return 'Net '.($this->isAdmin() ? 'consumption value' : 'quantity').$this->metric()['suffix'];
    }

    protected function getData(): array
    {
        $m = $this->metric();
        $svc = $this->analytics();
        $series = [];
        foreach ($this->fys() as $fy) {
            $series[$fy] = $svc->grouped('department', $this->forYear($m['filters'], $fy))->keyBy('label');
        }

        $labels = collect($series)->flatMap(fn ($rows) => $rows->map(fn ($r, $n) => [$n, (float) $r[$m['key']]]))->groupBy(0)->map(fn ($g) => $g->sum(1))
            ->filter(fn ($v) => $v != 0.0)->sortDesc()->keys()->values();

        if ($labels->isEmpty()) {
            return $this->emptyChart();
        }

        $datasets = [];
        foreach (array_values($this->fys()) as $i => $fy) {
            $datasets[] = ['label' => FinancialYear::label($fy), 'data' => $labels->map(fn ($n) => (float) ($series[$fy][$n][$m['key']] ?? 0))->all(), 'backgroundColor' => $this->seriesColor($i), 'borderRadius' => 4];
        }

        return ['datasets' => $datasets, 'labels' => $labels->all()];
    }

    protected function getOptions(): RawJs
    {
        $m = $this->metric();

        return $this->axisOptions(['xTitle' => 'Department', 'yTitle' => $m['axis'], 'currency' => $m['currency'], 'unit' => $m['unit'], 'legend' => true, 'labels' => false]);
    }
}
