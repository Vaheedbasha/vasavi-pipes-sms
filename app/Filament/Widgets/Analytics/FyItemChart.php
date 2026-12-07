<?php

namespace App\Filament\Widgets\Analytics;

use App\Services\Analytics\AnalyticsFilters;
use App\Support\FinancialYear;
use Filament\Support\RawJs;

/** Top items (by total across the compared years), one bar per financial year. */
class FyItemChart extends FyChart
{
    protected ?string $maxHeight = '420px';

    /** Hidden when the filters already narrow this chart's dimension to a single value. */
    public static function relevantFor(AnalyticsFilters $f): bool
    {
        return ! $f->itemId;
    }

    protected function getType(): string
    {
        return 'bar';
    }

    public function getHeading(): string
    {
        return 'Item-wise Consumption by Financial Year';
    }

    public function getDescription(): ?string
    {
        return 'Top 10 items across the compared years'.$this->metric()['suffix'];
    }

    protected function getData(): array
    {
        $m = $this->metric();
        $svc = $this->analytics();
        $series = [];
        foreach ($this->fys() as $fy) {
            $series[$fy] = $svc->grouped('item', $this->forYear($m['filters'], $fy))->keyBy('label');
        }

        $labels = collect($series)->flatMap(fn ($rows) => $rows->map(fn ($r, $n) => [$n, (float) $r[$m['key']]]))->groupBy(0)->map(fn ($g) => $g->sum(1))
            ->filter(fn ($v) => $v != 0.0)->sortDesc()->take(10)->keys()->values();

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

        return $this->axisOptions(['horizontal' => true, 'xTitle' => 'Item', 'yTitle' => $m['axis'], 'currency' => $m['currency'], 'unit' => $m['unit'], 'legend' => true, 'labels' => false]);
    }
}
