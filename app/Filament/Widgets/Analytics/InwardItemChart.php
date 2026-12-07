<?php

namespace App\Filament\Widgets\Analytics;

use App\Services\Analytics\AnalyticsFilters;
use Filament\Support\RawJs;

class InwardItemChart extends InwardChart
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
        return 'Item-wise Inward '.($this->isAdmin() ? 'Value' : 'Quantity');
    }

    public function getDescription(): ?string
    {
        return 'Top 10 items'.$this->metric()['suffix'];
    }

    protected function getData(): array
    {
        $m = $this->metric();
        $rows = $this->inward()->grouped('item', $m['filters'], 10)->filter(fn ($r) => (float) $r[$m['key']] != 0.0);

        if ($rows->isEmpty()) {
            return $this->emptyChart();
        }

        return [
            'datasets' => [['label' => $this->isAdmin() ? 'Inward value' : 'Quantity', 'data' => $rows->map(fn ($r) => (float) $r[$m['key']])->all(),
                'extra' => $rows->map(fn ($r) => 'Received '.$r['quantity'].' '.$r['uom'])->all(), 'backgroundColor' => '#15803D', 'borderRadius' => 4]],
            'labels' => $rows->pluck('label')->all(),
        ];
    }

    protected function getOptions(): RawJs
    {
        $m = $this->metric();

        return $this->axisOptions(['horizontal' => true, 'xTitle' => 'Item', 'yTitle' => $m['axis'], 'currency' => $m['currency'], 'unit' => $m['unit']]);
    }
}
