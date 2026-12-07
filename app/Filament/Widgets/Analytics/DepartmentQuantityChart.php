<?php

namespace App\Filament\Widgets\Analytics;

use App\Services\Analytics\AnalyticsFilters;
use App\Support\ChartPalette;
use Filament\Support\RawJs;

/** Department comparison in quantity. Always a single UOM, so quantities are never added across UOMs. */
class DepartmentQuantityChart extends AnalyticsChart
{
    protected ?string $heading = 'Department-wise Consumption Quantity';

    protected int|string|array $columnSpan = 'full';

    /** Hidden when the filters already narrow this chart's dimension to a single value. */
    public static function relevantFor(AnalyticsFilters $f): bool
    {
        return ! $f->departmentId;
    }

    protected function getType(): string
    {
        return 'bar';
    }

    public function getDescription(): ?string
    {
        [, $uom] = $this->quantityUom();

        return $uom ? "Net quantity consumed in {$uom} — change the UOM in the filter bar" : 'Net quantity consumed';
    }

    protected function getData(): array
    {
        [$uomId] = $this->quantityUom();
        $rows = $this->analytics()->grouped('department', $this->filters()->withUom($uomId))->filter(fn ($r) => (float) $r['net_qty'] != 0.0)
            ->sortByDesc(fn ($r) => (float) $r['net_qty'])->values();

        if ($rows->isEmpty()) {
            return $this->emptyChart();
        }

        return [
            'datasets' => [[
                'label' => 'Quantity',
                'data' => $rows->map(fn ($r) => (float) $r['net_qty'])->all(),
                'extra' => $rows->map(fn ($r) => 'Issued '.$r['outward_qty'].' · Returned '.$r['return_qty'])->all(),
                'backgroundColor' => ChartPalette::many($rows->pluck('label')),
                'borderRadius' => 4,
            ]],
            'labels' => $rows->pluck('label')->all(),
        ];
    }

    protected function getOptions(): RawJs
    {
        [, $uom] = $this->quantityUom();

        return $this->axisOptions(['xTitle' => 'Department', 'yTitle' => 'Quantity consumed ('.($uom ?: 'UOM').')', 'unit' => $uom]);
    }
}
