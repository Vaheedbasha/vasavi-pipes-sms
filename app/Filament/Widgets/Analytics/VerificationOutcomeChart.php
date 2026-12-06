<?php

namespace App\Filament\Widgets\Analytics;

class VerificationOutcomeChart extends VerificationChart
{
    protected function getType(): string
    {
        return 'doughnut';
    }

    public function getHeading(): string
    {
        return 'Count Outcome';
    }

    public function getDescription(): ?string
    {
        return 'Counted lines that matched, fell short or were in excess';
    }

    protected function getData(): array
    {
        $k = $this->verification()->kpis($this->filters());

        if ($k['counted'] === 0) {
            return $this->emptyChart();
        }

        return ['datasets' => [['data' => [$k['counted'] - $k['discrepancies'], $k['shortage_lines'], $k['excess_lines']], 'backgroundColor' => ['#15803D', '#B42318', '#2457C5']]], 'labels' => ['Matched', 'Shortage', 'Excess']];
    }

    protected function getOptions(): array
    {
        return ['maintainAspectRatio' => false, 'plugins' => ['legend' => ['display' => true, 'position' => 'right']], 'scales' => ['x' => ['display' => false], 'y' => ['display' => false]]];
    }
}
