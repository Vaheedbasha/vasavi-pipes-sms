<?php

namespace App\Filament\Widgets\Analytics;

use Illuminate\Support\Facades\Auth;

/** Rate actually paid per unit on inward receipts of the selected item, by month. Admin only. */
class ItemPurchaseRateChart extends ItemTrendChart
{
    public static function canView(): bool
    {
        return Auth::user()?->isAdmin() ?? false;
    }

    public function getHeading(): string
    {
        return 'Purchase Rate Over Time';
    }

    protected function key(): string
    {
        return 'rate';
    }

    protected function seriesLabel(): string
    {
        return 'Purchase rate';
    }

    protected function lineColor(): string
    {
        return '#B45309';
    }

    protected function yTitle(): string
    {
        return 'Rate paid per unit (₹)';
    }

    protected function money(): bool
    {
        return true;
    }
}
