<?php

namespace App\Filament\Widgets\Analytics;

use Filament\Support\RawJs;

class StockTopItemsChart extends StockChart
{
    protected function getType(): string
    {
        return 'bar';
    }

    public function getHeading(): string
    {
        return $this->isAdmin() ? 'Top Items by Stock Value' : 'Top Items by Stock Quantity';
    }

    public function getDescription(): ?string
    {
        return $this->isAdmin() ? 'Current stock value, top 10 items' : 'Quantity on hand, top 10 items in '.$this->quantityUom()[1];
    }

    protected function getData(): array
    {
        $f = $this->isAdmin() ? $this->filters() : $this->filters()->withUom($this->quantityUom()[0]);
        $rows = $this->stock()->topItems($f);

        if ($rows->isEmpty() || ($this->isAdmin() && (float) $rows->first()['value'] <= 0)) {
            return $this->emptyChart();
        }

        return [
            'datasets' => [[
                'label' => $this->isAdmin() ? 'Stock value' : 'Quantity',
                'data' => $rows->map(fn ($r) => (float) ($this->isAdmin() ? $r['value'] : $r['quantity']))->all(),
                'extra' => $rows->map(fn ($r) => 'On hand: '.$r['quantity'].' '.$r['uom'])->all(),
                'backgroundColor' => '#2457C5',
                'borderRadius' => 4,
            ]],
            'labels' => $rows->pluck('label')->all(),
        ];
    }

    protected function getOptions(): RawJs
    {
        $uom = $this->quantityUom()[1];

        return $this->axisOptions(['horizontal' => true, 'xTitle' => 'Item', 'yTitle' => $this->isAdmin() ? 'Stock value (₹)' : 'Quantity ('.$uom.')', 'currency' => $this->isAdmin(), 'unit' => $this->isAdmin() ? '' : $uom]);
    }
}
