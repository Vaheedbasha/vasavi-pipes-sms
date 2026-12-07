<?php

namespace App\Filament\Widgets\Analytics;

use App\Services\Analytics\AnalyticsFilters;
use App\Support\ChartPalette;
use Filament\Support\RawJs;

/** Supplier returns (posted = physically dispatched). Not part of Department consumption. */
class SupplierReturnsChart extends ReturnsChart
{
    /** Hidden when the filters already narrow this chart's dimension to a single value. */
    public static function relevantFor(AnalyticsFilters $f): bool
    {
        return ! $f->supplierId;
    }

    protected function getType(): string
    {
        return 'bar';
    }

    public function getHeading(): string
    {
        return 'Supplier Returns '.($this->isAdmin() ? 'Value' : 'Quantity');
    }

    public function getDescription(): ?string
    {
        [, $uom] = $this->quantityUom();

        return 'Dispatched returns by supplier'.($this->isAdmin() || ! $uom ? '' : " — in {$uom}");
    }

    protected function getData(): array
    {
        [$id] = $this->quantityUom();
        $key = $this->isAdmin() ? 'value' : 'quantity';
        $rows = $this->returns()->supplierReturns($this->isAdmin() ? $this->filters() : $this->filters()->withUom($id))->filter(fn ($r) => (float) $r[$key] > 0)->values();

        if ($rows->isEmpty()) {
            return $this->emptyChart();
        }

        return ['datasets' => [['label' => $this->isAdmin() ? 'Return value' : 'Quantity', 'data' => $rows->map(fn ($r) => (float) $r[$key])->all(),
            'extra' => $rows->map(fn ($r) => 'Quantity: '.$r['quantity'])->all(), 'backgroundColor' => ChartPalette::many($rows->pluck('label')), 'borderRadius' => 4]], 'labels' => $rows->pluck('label')->all()];
    }

    protected function getOptions(): RawJs
    {
        $uom = $this->quantityUom()[1];

        return $this->axisOptions(['xTitle' => 'Supplier', 'yTitle' => $this->isAdmin() ? 'Return value (₹)' : 'Quantity ('.$uom.')', 'currency' => $this->isAdmin(), 'unit' => $this->isAdmin() ? '' : $uom]);
    }
}
