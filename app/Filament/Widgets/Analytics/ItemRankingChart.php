<?php

namespace App\Filament\Widgets\Analytics;

use App\Services\Analytics\AnalyticsFilters;
use Filament\Support\RawJs;

/** Highest-consuming items (horizontal bars). Admin: ₹ value. Others: quantity within one UOM. */
class ItemRankingChart extends AnalyticsChart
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
        return 'Highest-consuming Items';
    }

    public function getDescription(): ?string
    {
        return 'Top 10 items by net '.($this->isAdmin() ? 'consumption value' : 'quantity').$this->metric()['suffix'];
    }

    protected function getData(): array
    {
        $m = $this->metric();
        $rows = $this->analytics()->grouped('item', $m['filters'], 10)->filter(fn ($r) => (float) $r[$m['key']] != 0.0);

        if ($rows->isEmpty()) {
            return $this->emptyChart();
        }

        return [
            'datasets' => [[
                'label' => $this->isAdmin() ? 'Net value' : 'Quantity',
                'data' => $rows->map(fn ($r) => (float) $r[$m['key']])->all(),
                'extra' => $rows->map(fn ($r) => 'Unit of measure: '.$r['uom'])->all(),
                'backgroundColor' => '#2457C5',
                'borderRadius' => 4,
            ]],
            'labels' => $rows->pluck('label')->all(),
        ];
    }

    protected function getOptions(): RawJs
    {
        $m = $this->metric();

        return $this->axisOptions(['horizontal' => true, 'xTitle' => 'Item', 'yTitle' => $m['axis'], 'currency' => $m['currency'], 'unit' => $m['unit']]);
    }
}
