<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\HasAnalyticsFilterForm;
use App\Filament\Widgets\Analytics\FyAnnualChart;
use App\Filament\Widgets\Analytics\FyDepartmentChart;
use App\Filament\Widgets\Analytics\FyDetailTable;
use App\Filament\Widgets\Analytics\FyItemChart;
use App\Filament\Widgets\Analytics\FyKpisWidget;
use App\Filament\Widgets\Analytics\FyMonthlyChart;
use App\Support\FinancialYear;
use BackedEnum;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Support\Icons\Heroicon;

/** Current financial year against previous years: annual totals, departments, items and months. */
class FinancialYearComparison extends BaseDashboard
{
    use HasAnalyticsFilterForm;

    protected static string $routePath = 'analytics/financial-year';

    protected static ?string $title = 'Financial Year Comparison';

    protected static ?string $navigationLabel = 'Financial Year Comparison';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|\UnitEnum|null $navigationGroup = 'Reports';

    protected static ?int $navigationSort = 7;

    protected function filterFieldKeys(): array
    {
        return ['compare', 'department', 'machine', 'category', 'item', 'uom'];
    }

    protected function defaultCompare(): array
    {
        return [FinancialYear::current(), FinancialYear::current() - 1, FinancialYear::current() - 2];
    }

    public function getWidgets(): array
    {
        return [FyKpisWidget::class, FyAnnualChart::class, FyDepartmentChart::class, FyMonthlyChart::class, FyItemChart::class, FyDetailTable::class];
    }

    public function getColumns(): int|array
    {
        return ['default' => 1, 'xl' => 1];
    }
}
