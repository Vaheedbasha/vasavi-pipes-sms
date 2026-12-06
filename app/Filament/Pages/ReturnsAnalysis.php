<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\HasAnalyticsFilterForm;
use App\Filament\Widgets\Analytics\DepartmentReturnsDetailTable;
use App\Filament\Widgets\Analytics\DepartmentReturnsStackedChart;
use App\Filament\Widgets\Analytics\DepartmentReturnValueChart;
use App\Filament\Widgets\Analytics\ReturnsKpisWidget;
use App\Filament\Widgets\Analytics\ReturnsTrendChart;
use App\Filament\Widgets\Analytics\SupplierReturnsChart;
use App\Filament\Widgets\Analytics\SupplierReturnsDetailTable;
use BackedEnum;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Support\Icons\Heroicon;

class ReturnsAnalysis extends BaseDashboard
{
    use HasAnalyticsFilterForm;

    protected static string $routePath = 'analytics/returns';

    protected static ?string $title = 'Returns Analysis';

    protected static ?string $navigationLabel = 'Returns Analysis';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUturnLeft;

    protected static string|\UnitEnum|null $navigationGroup = 'Reports';

    protected static ?int $navigationSort = 5;

    protected function filterFieldKeys(): array
    {
        return ['fy', 'from', 'to', 'department', 'machine', 'supplier', 'category', 'item', 'uom'];
    }

    public function getWidgets(): array
    {
        return [ReturnsKpisWidget::class, DepartmentReturnsStackedChart::class, DepartmentReturnValueChart::class, SupplierReturnsChart::class, ReturnsTrendChart::class, DepartmentReturnsDetailTable::class, SupplierReturnsDetailTable::class];
    }

    public function getColumns(): int|array
    {
        return ['default' => 1, 'xl' => 2];
    }
}
