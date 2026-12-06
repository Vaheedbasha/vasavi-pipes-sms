<?php

namespace App\Filament\Widgets\Analytics;

use App\Services\Analytics\AnalyticsFilters;
use App\Services\Analytics\StockAnalytics;
use Illuminate\Support\Facades\Auth;

abstract class StockChart extends AnalyticsChart
{
    protected function stock(): StockAnalytics
    {
        return new StockAnalytics(Auth::user());
    }

    protected function uomOptions(AnalyticsFilters $f): array
    {
        return $this->stock()->uomOptions($f);
    }
}
