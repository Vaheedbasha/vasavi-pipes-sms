<?php

namespace App\Filament\Widgets\Analytics;

use Carbon\CarbonImmutable;
use Filament\Support\RawJs;

/** Monthly returns: Department (accepted) vs Supplier. Admin: value. Others: the rows are quantity in mixed UOMs, so counts of returns are not charted. */
class ReturnsTrendChart extends ReturnsChart
{
    protected int|string|array $columnSpan = 'full';

    protected function getType(): string
    {
        return 'line';
    }

    public function getHeading(): string
    {
        return 'Monthly Return Trend';
    }

    public function getDescription(): ?string
    {
        [, $uom] = $this->quantityUom();

        return $this->isAdmin() ? 'Accepted Department returns vs Supplier returns (₹)' : 'Quantity per month'.($uom ? " in {$uom}" : '');
    }

    protected function getData(): array
    {
        [$id] = $this->quantityUom();
        $data = $this->returns()->monthly($this->isAdmin() ? $this->filters() : $this->filters()->withUom($id));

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
                ['label' => 'Department returns (accepted)', 'data' => $series('department'), 'borderColor' => '#15803D', 'backgroundColor' => 'rgba(21,128,61,.1)', 'tension' => 0.35, 'pointRadius' => 4],
                ['label' => 'Supplier returns', 'data' => $series('supplier'), 'borderColor' => '#F28C28', 'backgroundColor' => 'rgba(242,140,40,.1)', 'tension' => 0.35, 'pointRadius' => 4],
            ],
            'labels' => collect($months)->map(fn ($d) => $d->format('M Y'))->all(),
        ];
    }

    protected function getOptions(): RawJs
    {
        $uom = $this->quantityUom()[1];

        return $this->axisOptions(['xTitle' => 'Month', 'yTitle' => $this->isAdmin() ? 'Return value (₹)' : 'Quantity ('.$uom.')', 'currency' => $this->isAdmin(), 'unit' => $this->isAdmin() ? '' : $uom, 'legend' => true, 'labels' => false]);
    }
}
