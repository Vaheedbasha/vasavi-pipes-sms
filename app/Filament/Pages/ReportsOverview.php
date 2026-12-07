<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\HasAnalyticsFilterForm;
use App\Filament\Widgets\Analytics\OverviewKpisWidget;
use App\Filament\Widgets\Analytics\StockBridgeChart;
use BackedEnum;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Support\Icons\Heroicon;

/** Reports landing page: headline numbers across stock, inward, outward and approvals, plus the opening-to-closing stock bridge. */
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
        return ['fy', 'from', 'to', 'category', 'item'];
    }

    public function getWidgets(): array
    {
        return [OverviewKpisWidget::class, StockBridgeChart::class];
    }

    public function getColumns(): int|array
    {
        return 1;
    }
}
