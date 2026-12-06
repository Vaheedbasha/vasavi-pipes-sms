<?php

namespace App\Filament\Widgets\Analytics;

use App\Services\Analytics\AnalyticsFilters;
use App\Services\Analytics\InwardAnalytics;
use Illuminate\Support\Facades\Auth;

/** Base for Inward charts: value (₹) for Admin, otherwise quantity in a single UOM. */
abstract class InwardChart extends AnalyticsChart
{
    protected function inward(): InwardAnalytics
    {
        return new InwardAnalytics(Auth::user());
    }

    protected function uomOptions(AnalyticsFilters $f): array
    {
        return $this->inward()->uomOptions($f);
    }

    /** @return array{key: string, filters: AnalyticsFilters, currency: bool, unit: string, axis: string, suffix: string} */
    protected function metric(): array
    {
        if ($this->isAdmin()) {
            return ['key' => 'value', 'filters' => $this->filters(), 'currency' => true, 'unit' => '', 'axis' => 'Inward value (₹)', 'suffix' => ''];
        }

        [$id, $uom] = $this->quantityUom();

        return ['key' => 'quantity', 'filters' => $this->filters()->withUom($id), 'currency' => false, 'unit' => $uom, 'axis' => 'Quantity received ('.($uom ?: 'UOM').')', 'suffix' => $uom ? ' — in '.$uom : ''];
    }
}
