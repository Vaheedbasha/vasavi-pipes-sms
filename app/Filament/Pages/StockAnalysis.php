<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\HasAnalyticsFilterForm;
use App\Filament\Widgets\Analytics\ItemStockLevelChart;
use App\Filament\Widgets\Analytics\ItemUnitCostChart;
use App\Filament\Widgets\Analytics\StockCategoryChart;
use App\Filament\Widgets\Analytics\StockDetailTable;
use App\Filament\Widgets\Analytics\StockKpisWidget;
use App\Filament\Widgets\Analytics\StockReorderChart;
use App\Filament\Widgets\Analytics\StockTopItemsChart;
use App\Filament\Widgets\Analytics\StockValuationTrendChart;
use BackedEnum;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Support\Icons\Heroicon;

class StockAnalysis extends BaseDashboard
{
    use HasAnalyticsFilterForm;

    protected static string $routePath = 'analytics/stock';

    protected static ?string $title = 'Stock Analysis';

    protected static ?string $navigationLabel = 'Stock Analysis';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static string|\UnitEnum|null $navigationGroup = 'Reports';

    protected static ?int $navigationSort = 3;

    protected function filterFieldKeys(): array
    {
        return ['category', 'item', 'uom', 'fy', 'from', 'to'];
    }

    public function getWidgets(): array
    {
        return [StockKpisWidget::class, StockCategoryChart::class, StockTopItemsChart::class, StockReorderChart::class, ItemStockLevelChart::class, ItemUnitCostChart::class, StockValuationTrendChart::class, StockDetailTable::class];
    }

    public function getColumns(): int|array
    {
        return ['default' => 1, 'xl' => 2];
    }
}
