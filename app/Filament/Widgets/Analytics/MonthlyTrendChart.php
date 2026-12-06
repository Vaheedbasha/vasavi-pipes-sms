<?php

namespace App\Filament\Widgets\Analytics;

use Carbon\CarbonImmutable;
use Filament\Support\RawJs;

/** Month-by-month net consumption (line). Gaps between the first and last month are filled with zero. */
class MonthlyTrendChart extends AnalyticsChart
{
    protected int|string|array $columnSpan = 'full';

    protected function getType(): string
    {
        return 'line';
    }

    public function getHeading(): string
    {
        return 'Monthly Consumption Trend';
    }

    public function getDescription(): ?string
    {
        return 'Net '.($this->isAdmin() ? 'consumption value' : 'quantity').' per month'.$this->metric()['suffix'];
    }

    protected function getData(): array
    {
        $m = $this->metric();
        $rows = $this->analytics()->grouped('month', $m['filters'])->keyBy('key');

        if ($rows->isEmpty()) {
            return $this->emptyChart();
        }

        $first = CarbonImmutable::createFromFormat('!Y-m', $rows->keys()->first());
        $last = CarbonImmutable::createFromFormat('!Y-m', $rows->keys()->last());
        $months = [];
        for ($d = $first; $d <= $last; $d = $d->addMonth()) {
            $months[] = $d;
        }

        return [
            'datasets' => [[
                'label' => $this->isAdmin() ? 'Net value' : 'Quantity',
                'data' => collect($months)->map(fn ($d) => (float) ($rows[$d->format('Y-m')][$m['key']] ?? 0))->all(),
                'borderColor' => '#2457C5',
                'backgroundColor' => 'rgba(36,87,197,.12)',
                'fill' => true,
                'tension' => 0.35,
                'pointRadius' => 4,
            ]],
            'labels' => collect($months)->map(fn ($d) => $d->format('M Y'))->all(),
        ];
    }

    protected function getOptions(): RawJs
    {
        $m = $this->metric();

        return $this->axisOptions(['xTitle' => 'Month', 'yTitle' => $m['axis'], 'currency' => $m['currency'], 'unit' => $m['unit'], 'labels' => false]);
    }
}
