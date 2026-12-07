<?php

namespace App\Filament\Widgets\Analytics;

/** Month-end quantity of the selected item (all roles; quantity in the item's own UOM). */
class ItemStockLevelChart extends ItemTrendChart
{
    public function getHeading(): string
    {
        return 'Stock Level Over Time';
    }

    protected function key(): string
    {
        return 'qty';
    }

    protected function seriesLabel(): string
    {
        return 'Month-end stock';
    }

    protected function lineColor(): string
    {
        return '#2457C5';
    }

    protected function yTitle(): string
    {
        return 'Quantity on hand';
    }

    protected function money(): bool
    {
        return false;
    }
}
