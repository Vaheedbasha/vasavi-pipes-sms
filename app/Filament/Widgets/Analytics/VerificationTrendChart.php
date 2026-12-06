<?php

namespace App\Filament\Widgets\Analytics;

use Carbon\CarbonImmutable;
use Filament\Support\RawJs;

class VerificationTrendChart extends VerificationChart
{
    protected int|string|array $columnSpan = 'full';

    protected function getType(): string
    {
        return 'bar';
    }

    public function getHeading(): string
    {
        return 'Monthly Shortage and Excess';
    }

    public function getDescription(): ?string
    {
        $m = $this->vmetric();

        return 'By count date'.($this->isAdmin() ? ' (₹)' : ' in '.($m['unit'] ?: 'UOM'));
    }

    protected function getData(): array
    {
        $data = $this->verification()->monthly($this->vmetric()['filters']);

        if ($data === []) {
            return $this->emptyChart();
        }

        $keys = array_keys($data);
        $months = [];
        for ($d = CarbonImmutable::createFromFormat('!Y-m', reset($keys)); $d <= CarbonImmutable::createFromFormat('!Y-m', end($keys)); $d = $d->addMonth()) {
            $months[] = $d;
        }
        $series = fn (string $k) => collect($months)->map(fn ($d) => (float) ($data[$d->format('Y-m')][$k] ?? 0))->all();

        return [
            'datasets' => [
                ['label' => 'Shortage', 'data' => $series('shortage'), 'backgroundColor' => '#B42318', 'borderRadius' => 4],
                ['label' => 'Excess', 'data' => $series('excess'), 'backgroundColor' => '#15803D', 'borderRadius' => 4],
            ],
            'labels' => collect($months)->map(fn ($d) => $d->format('M Y'))->all(),
        ];
    }

    protected function getOptions(): RawJs
    {
        $m = $this->vmetric();

        return $this->axisOptions(['xTitle' => 'Count month', 'yTitle' => $m['axis'], 'currency' => $m['currency'], 'unit' => $m['unit'], 'legend' => true]);
    }
}
