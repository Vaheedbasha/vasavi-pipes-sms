<?php

namespace App\Filament\Widgets\Analytics;

use App\Services\Analytics\AnalyticsFilters;
use App\Services\Analytics\VerificationAnalytics;
use Illuminate\Support\Facades\Auth;

abstract class VerificationChart extends AnalyticsChart
{
    protected function verification(): VerificationAnalytics
    {
        return new VerificationAnalytics(Auth::user());
    }

    protected function uomOptions(AnalyticsFilters $f): array
    {
        return $this->verification()->uomOptions($f);
    }

    /** @return array{currency: bool, unit: string, axis: string, filters: AnalyticsFilters} */
    protected function vmetric(): array
    {
        if ($this->isAdmin()) {
            return ['currency' => true, 'unit' => '', 'axis' => 'Adjustment value (₹)', 'filters' => $this->filters()];
        }

        [$id, $uom] = $this->quantityUom();

        return ['currency' => false, 'unit' => $uom, 'axis' => 'Variance quantity ('.($uom ?: 'UOM').')', 'filters' => $this->filters()->withUom($id)];
    }
}
