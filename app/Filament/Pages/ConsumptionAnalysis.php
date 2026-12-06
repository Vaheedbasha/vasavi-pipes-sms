<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\HasAnalyticsFilterForm;
use App\Filament\Widgets\Analytics\CategoryShareChart;
use App\Filament\Widgets\Analytics\ConsumptionDetailTable;
use App\Filament\Widgets\Analytics\ConsumptionKpisWidget;
use App\Filament\Widgets\Analytics\DepartmentQuantityChart;
use App\Filament\Widgets\Analytics\DepartmentValueChart;
use App\Filament\Widgets\Analytics\ItemRankingChart;
use App\Filament\Widgets\Analytics\MachineConsumptionChart;
use App\Filament\Widgets\Analytics\MonthlyTrendChart;
use BackedEnum;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Support\Icons\Heroicon;

/** Outward and consumption analysis: Department, Machine, Item and Category, with trend and detail rows. */
class ConsumptionAnalysis extends BaseDashboard
{
    use HasAnalyticsFilterForm;

    protected static string $routePath = 'analytics/consumption';

    protected static ?string $title = 'Outward & Consumption Analysis';

    protected static ?string $navigationLabel = 'Consumption Analysis';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|\UnitEnum|null $navigationGroup = 'Reports';

    protected static ?int $navigationSort = 2;

    protected function filterFieldKeys(): array
    {
        return ['fy', 'from', 'to', 'department', 'machine', 'category', 'item', 'uom', 'compare'];
    }

    public function getWidgets(): array
    {
        return [
            ConsumptionKpisWidget::class,
            DepartmentValueChart::class,
            DepartmentQuantityChart::class,
            MachineConsumptionChart::class,
            ItemRankingChart::class,
            CategoryShareChart::class,
            MonthlyTrendChart::class,
            ConsumptionDetailTable::class,
        ];
    }

    public function getColumns(): int|array
    {
        return ['default' => 1, 'xl' => 2];
    }
}
