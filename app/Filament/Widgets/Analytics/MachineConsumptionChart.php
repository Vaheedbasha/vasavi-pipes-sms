<?php

namespace App\Filament\Widgets\Analytics;

use App\Services\Analytics\AnalyticsFilters;
use App\Support\ChartPalette;
use Filament\Support\RawJs;

/** Top Machines within each Department (a Machine shared by two Departments appears once per Department). */
class MachineConsumptionChart extends AnalyticsChart
{
    /** Hidden when the filters already narrow this chart's dimension to a single value. */
    public static function relevantFor(AnalyticsFilters $f): bool
    {
        return $f->machine === null;
    }

    protected function getType(): string
    {
        return 'bar';
    }

    public function getHeading(): string
    {
        return 'Machine-wise Consumption '.($this->isAdmin() ? 'Value' : 'Quantity');
    }

    public function getDescription(): ?string
    {
        return 'Top 10 Department / Machine combinations'.$this->metric()['suffix'];
    }

    protected function getData(): array
    {
        $m = $this->metric();
        $rows = $this->analytics()->grouped('machine', $m['filters'], 10)->filter(fn ($r) => (float) $r[$m['key']] != 0.0);

        if ($rows->isEmpty()) {
            return $this->emptyChart();
        }

        return [
            'datasets' => [[
                'label' => $this->isAdmin() ? 'Net value' : 'Quantity',
                'data' => $rows->map(fn ($r) => (float) $r[$m['key']])->all(),
                'backgroundColor' => ChartPalette::many($rows->map(fn ($r) => explode(' – ', $r['label'])[0])),
                'borderRadius' => 4,
            ]],
            'labels' => $rows->pluck('label')->all(),
        ];
    }

    protected function getOptions(): RawJs
    {
        $m = $this->metric();

        return $this->axisOptions(['horizontal' => true, 'xTitle' => 'Department – Machine', 'yTitle' => $m['axis'], 'currency' => $m['currency'], 'unit' => $m['unit']]);
    }
}
