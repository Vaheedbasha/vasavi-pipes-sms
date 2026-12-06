<?php

namespace App\Filament\Widgets\Analytics;

use App\Services\Analytics\AnalyticsFilters;
use App\Support\FinancialYear;
use Filament\Support\RawJs;

/** Inward per financial year. Ignores the page period so years can always be compared. */
class InwardFinancialYearChart extends InwardChart
{
    protected function getType(): string
    {
        return 'bar';
    }

    public function getHeading(): string
    {
        return 'Inward by Financial Year';
    }

    public function getDescription(): ?string
    {
        return 'All years with inward activity (page period ignored)'.$this->metric()['suffix'];
    }

    protected function getData(): array
    {
        $m = $this->metric();
        $all = new AnalyticsFilters(null, null, null, null, null, $m['filters']->categoryId, $m['filters']->itemId, $m['filters']->supplierId, $m['filters']->uomId);
        $rows = $this->inward()->grouped('fy', $all);

        if ($rows->isEmpty()) {
            return $this->emptyChart();
        }

        return [
            'datasets' => [['label' => $this->isAdmin() ? 'Inward value' : 'Quantity', 'data' => $rows->map(fn ($r) => (float) $r[$m['key']])->all(), 'backgroundColor' => '#2457C5', 'borderRadius' => 4]],
            'labels' => $rows->map(fn ($r) => FinancialYear::label((int) $r['key']))->all(),
        ];
    }

    protected function getOptions(): RawJs
    {
        $m = $this->metric();

        return $this->axisOptions(['xTitle' => 'Financial year', 'yTitle' => $m['axis'], 'currency' => $m['currency'], 'unit' => $m['unit']]);
    }
}
