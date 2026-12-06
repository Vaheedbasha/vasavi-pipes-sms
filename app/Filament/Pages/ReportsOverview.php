<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\HasAnalyticsFilterForm;
use App\Filament\Widgets\Analytics\ConsumptionKpisWidget;
use App\Filament\Widgets\Analytics\DepartmentQuantityChart;
use App\Filament\Widgets\Analytics\DepartmentValueChart;
use App\Filament\Widgets\Analytics\ItemRankingChart;
use App\Filament\Widgets\Analytics\MonthlyTrendChart;
use BackedEnum;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Support\Icons\Heroicon;

/** Reports landing page: headline KPIs and the key consumption charts under one filter bar. */
class ReportsOverview extends BaseDashboard
{
    use HasAnalyticsFilterForm;

    protected static string $routePath = 'analytics/overview';

    protected static ?string $title = 'Reports Overview';

    protected static ?string $navigationLabel = 'Overview';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPresentationChartLine;

    protected static string|\UnitEnum|null $navigationGroup = 'Reports';

    protected static ?int $navigationSort = 1;

    protected function filterFieldKeys(): array
    {
        return ['fy', 'from', 'to', 'department', 'machine', 'category', 'item', 'uom', 'compare'];
    }

    public function getWidgets(): array
    {
        return [ConsumptionKpisWidget::class, DepartmentValueChart::class, DepartmentQuantityChart::class, MonthlyTrendChart::class, ItemRankingChart::class];
    }

    public function getColumns(): int|array
    {
        return ['default' => 1, 'xl' => 2];
    }
}
