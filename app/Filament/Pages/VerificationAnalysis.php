<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\HasAnalyticsFilterForm;
use App\Filament\Widgets\Analytics\VerificationCategoryChart;
use App\Filament\Widgets\Analytics\VerificationDetailTable;
use App\Filament\Widgets\Analytics\VerificationItemChart;
use App\Filament\Widgets\Analytics\VerificationKpisWidget;
use App\Filament\Widgets\Analytics\VerificationOutcomeChart;
use App\Filament\Widgets\Analytics\VerificationTrendChart;
use BackedEnum;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Support\Icons\Heroicon;

/** Physical Stock Verification: discrepancies, shortage vs excess, item adjustments. Posted verifications only. */
class VerificationAnalysis extends BaseDashboard
{
    use HasAnalyticsFilterForm;

    protected static string $routePath = 'analytics/verification';

    protected static ?string $title = 'Physical Stock Verification Analysis';

    protected static ?string $navigationLabel = 'Stock Verification';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static string|\UnitEnum|null $navigationGroup = 'Reports';

    protected static ?int $navigationSort = 6;

    protected function filterFieldKeys(): array
    {
        return ['fy', 'from', 'to', 'category', 'item', 'uom'];
    }

    public function getWidgets(): array
    {
        return [VerificationKpisWidget::class, VerificationOutcomeChart::class, VerificationCategoryChart::class, VerificationItemChart::class, VerificationTrendChart::class, VerificationDetailTable::class];
    }

    public function getColumns(): int|array
    {
        return ['default' => 1, 'xl' => 2];
    }
}
