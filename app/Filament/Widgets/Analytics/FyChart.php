<?php

namespace App\Filament\Widgets\Analytics;

use App\Services\Analytics\AnalyticsFilters;
use App\Support\ChartPalette;
use App\Support\FinancialYear;

/** Base for Financial-year comparison charts: one series per selected year (default: current and two previous). */
abstract class FyChart extends AnalyticsChart
{
    protected int|string|array $columnSpan = 'full';

    /** @return array<int, int> financial-year start years, oldest first */
    protected function fys(): array
    {
        $selected = $this->filters()->compare;
        $years = $selected !== [] ? $selected : [FinancialYear::current(), FinancialYear::current() - 1, FinancialYear::current() - 2];
        sort($years);

        return array_values(array_unique($years));
    }

    /** Filters for one financial year, keeping the page's other filters. */
    protected function forYear(AnalyticsFilters $base, int $fy): AnalyticsFilters
    {
        return $base->withRange(...FinancialYear::range($fy));
    }

    protected function seriesColor(int $index): string
    {
        return ChartPalette::series($index);
    }
}
