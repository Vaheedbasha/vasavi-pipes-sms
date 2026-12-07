<?php

namespace App\Filament\Widgets\Analytics;

use App\Services\Analytics\AnalyticsFilters;
use Filament\Support\RawJs;

/** Accepted vs rejected return quantity per Department (single UOM). Rejected quantity never restocks. */
class DepartmentReturnsStackedChart extends ReturnsChart
{
    /** Hidden when the filters already narrow this chart's dimension to a single value. */
    public static function relevantFor(AnalyticsFilters $f): bool
    {
        return ! $f->departmentId;
    }

    protected function getType(): string
    {
        return 'bar';
    }

    public function getHeading(): string
    {
        return 'Department Returns: Accepted vs Rejected';
    }

    public function getDescription(): ?string
    {
        [, $uom] = $this->quantityUom();

        return $uom ? "Returned quantity in {$uom}" : 'Returned quantity';
    }

    protected function getData(): array
    {
        [$id] = $this->quantityUom();
        $rows = $this->returns()->departmentReturns($this->filters()->withUom($id))->filter(fn ($r) => (float) $r['received'] > 0)->sortByDesc(fn ($r) => (float) $r['received'])->values();

        if ($rows->isEmpty()) {
            return $this->emptyChart();
        }

        return [
            'datasets' => [
                ['label' => 'Accepted (restocked)', 'data' => $rows->map(fn ($r) => (float) $r['accepted'])->all(), 'backgroundColor' => '#15803D', 'borderRadius' => 4],
                ['label' => 'Rejected (not restocked)', 'data' => $rows->map(fn ($r) => (float) $r['rejected'])->all(), 'backgroundColor' => '#B42318', 'borderRadius' => 4],
            ],
            'labels' => $rows->pluck('label')->all(),
        ];
    }

    protected function getOptions(): RawJs
    {
        $uom = $this->quantityUom()[1];

        return $this->axisOptions(['xTitle' => 'Department', 'yTitle' => 'Returned quantity ('.($uom ?: 'UOM').')', 'unit' => $uom, 'stacked' => true, 'legend' => true, 'labels' => false]);
    }
}
