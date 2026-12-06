<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\HasAnalyticsFilterForm;
use App\Filament\Widgets\Analytics\InwardCategoryChart;
use App\Filament\Widgets\Analytics\InwardDetailTable;
use App\Filament\Widgets\Analytics\InwardFinancialYearChart;
use App\Filament\Widgets\Analytics\InwardItemChart;
use App\Filament\Widgets\Analytics\InwardKpisWidget;
use App\Filament\Widgets\Analytics\InwardMonthlyChart;
use App\Filament\Widgets\Analytics\InwardSupplierChart;
use BackedEnum;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Support\Icons\Heroicon;

class InwardAnalysis extends BaseDashboard
{
    use HasAnalyticsFilterForm;

    protected static string $routePath = 'analytics/inward';

    protected static ?string $title = 'Inward Analysis';

    protected static ?string $navigationLabel = 'Inward Analysis';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowDownTray;

    protected static string|\UnitEnum|null $navigationGroup = 'Reports';

    protected static ?int $navigationSort = 4;

    protected function filterFieldKeys(): array
    {
        return ['fy', 'from', 'to', 'supplier', 'category', 'item', 'uom'];
    }

    public function getWidgets(): array
    {
        return [InwardKpisWidget::class, InwardMonthlyChart::class, InwardSupplierChart::class, InwardItemChart::class, InwardCategoryChart::class, InwardFinancialYearChart::class, InwardDetailTable::class];
    }

    public function getColumns(): int|array
    {
        return ['default' => 1, 'xl' => 2];
    }
}
