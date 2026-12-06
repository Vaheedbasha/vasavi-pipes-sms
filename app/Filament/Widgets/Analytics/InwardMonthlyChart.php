<?php

namespace App\Filament\Widgets\Analytics;

use Carbon\CarbonImmutable;
use Filament\Support\RawJs;

/** Monthly inward: value for Admin, quantity (one UOM) for everyone else. */
class InwardMonthlyChart extends InwardChart
{
    protected int|string|array $columnSpan = 'full';

    protected function getType(): string
    {
        return 'line';
    }

    public function getHeading(): string
    {
        return 'Monthly Inward '.($this->isAdmin() ? 'Value' : 'Quantity');
    }

    public function getDescription(): ?string
    {
        return 'Posted inward per month'.$this->metric()['suffix'];
    }

    protected function getData(): array
    {
        $m = $this->metric();
        $rows = $this->inward()->grouped('month', $m['filters'])->keyBy('key');

        if ($rows->isEmpty()) {
            return $this->emptyChart();
        }

        $months = [];
        for ($d = CarbonImmutable::createFromFormat('!Y-m', $rows->keys()->first()); $d <= CarbonImmutable::createFromFormat('!Y-m', $rows->keys()->last()); $d = $d->addMonth()) {
            $months[] = $d;
        }

        return [
            'datasets' => [['label' => $this->isAdmin() ? 'Inward value' : 'Quantity', 'data' => collect($months)->map(fn ($d) => (float) ($rows[$d->format('Y-m')][$m['key']] ?? 0))->all(),
                'borderColor' => '#15803D', 'backgroundColor' => 'rgba(21,128,61,.12)', 'fill' => true, 'tension' => 0.35, 'pointRadius' => 4]],
            'labels' => collect($months)->map(fn ($d) => $d->format('M Y'))->all(),
        ];
    }

    protected function getOptions(): RawJs
    {
        $m = $this->metric();

        return $this->axisOptions(['xTitle' => 'Month', 'yTitle' => $m['axis'], 'currency' => $m['currency'], 'unit' => $m['unit'], 'labels' => false]);
    }
}
