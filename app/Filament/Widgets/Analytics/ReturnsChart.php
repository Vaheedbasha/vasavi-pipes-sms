<?php

namespace App\Filament\Widgets\Analytics;

use App\Services\Analytics\AnalyticsFilters;
use App\Services\Analytics\ReturnsAnalytics;
use Illuminate\Support\Facades\Auth;

abstract class ReturnsChart extends AnalyticsChart
{
    protected function returns(): ReturnsAnalytics
    {
        return new ReturnsAnalytics(Auth::user());
    }

    protected function uomOptions(AnalyticsFilters $f): array
    {
        return $this->returns()->uomOptions($f);
    }
}
