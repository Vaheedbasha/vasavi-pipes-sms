<?php

namespace App\Filament\Widgets\Analytics;

class StockDistributionChart extends StockChart
{
    protected function getType(): string
    {
        return 'doughnut';
    }

    public function getHeading(): string
    {
        return 'Stock Distribution';
    }

    public function getDescription(): ?string
    {
        return 'Items by stock level against their minimum';
    }

    protected function getData(): array
    {
        $d = $this->stock()->distribution($this->filters());

        if (array_sum($d) === 0) {
            return $this->emptyChart();
        }

        return ['datasets' => [['data' => array_values($d), 'backgroundColor' => ['#15803D', '#B45309', '#B42318']]], 'labels' => ['Healthy', 'Low', 'Out of stock']];
    }

    protected function getOptions(): array
    {
        return ['maintainAspectRatio' => false, 'plugins' => ['legend' => ['display' => true, 'position' => 'right']], 'scales' => ['x' => ['display' => false], 'y' => ['display' => false]]];
    }
}
