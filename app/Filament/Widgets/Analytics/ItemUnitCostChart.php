<?php

namespace App\Filament\Widgets\Analytics;

use Illuminate\Support\Facades\Auth;

/** Weighted-average cost per unit of the selected item at each month end. Admin only. */
class ItemUnitCostChart extends ItemTrendChart
{
    public static function canView(): bool
    {
        return Auth::user()?->isAdmin() ?? false;
    }

    public function getHeading(): string
    {
        return 'Average Cost per Unit Over Time';
    }

    protected function key(): string
    {
        return 'cost';
    }

    protected function seriesLabel(): string
    {
        return 'Weighted average cost';
    }

    protected function lineColor(): string
    {
        return '#15803D';
    }

    protected function yTitle(): string
    {
        return 'Cost per unit (₹)';
    }

    protected function money(): bool
    {
        return true;
    }
}
