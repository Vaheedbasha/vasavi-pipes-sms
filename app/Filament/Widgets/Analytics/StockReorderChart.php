<?php

namespace App\Filament\Widgets\Analytics;

use App\Services\Analytics\AnalyticsFilters;
use Filament\Support\RawJs;

class StockReorderChart extends StockChart
{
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
        return 'Reorder Analysis: Low-stock Items';
    }

    public function getDescription(): ?string
    {
        return 'Stock as % of the item minimum (100% = at minimum); most urgent first';
    }

    protected function getData(): array
    {
        $rows = $this->stock()->lowStock($this->filters());

        if ($rows->isEmpty()) {
            return $this->emptyChart();
        }

        return [
            'datasets' => [[
                'label' => '% of minimum',
                'data' => $rows->pluck('pct')->all(),
                'valueText' => $rows->map(fn ($r) => $r['pct'] <= 0 ? 'Out of stock' : null)->all(),
                'extra' => $rows->map(fn ($r) => 'Stock '.$r['quantity'].' '.$r['uom'].' · Minimum '.$r['minimum'].' '.$r['uom'])->all(),
                'backgroundColor' => $rows->map(fn ($r) => $r['pct'] <= 0 ? '#B42318' : '#B45309')->all(),
                'borderRadius' => 4,
            ]],
            'labels' => $rows->pluck('label')->all(),
        ];
    }

    protected function getOptions(): RawJs
    {
        return $this->axisOptions(['horizontal' => true, 'xTitle' => 'Item', 'yTitle' => 'Stock as % of minimum', 'unit' => '%']);
    }
}
