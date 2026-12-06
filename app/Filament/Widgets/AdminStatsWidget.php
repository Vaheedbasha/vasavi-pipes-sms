<?php

namespace App\Filament\Widgets;

use App\Services\DashboardData;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Auth;

/** Admin operational summary, including valuation (Admin-only). */
class AdminStatsWidget extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected static bool $isLazy = false;

    protected ?string $pollingInterval = null;

    public static function canView(): bool
    {
        return Auth::user()?->isAdmin() ?? false;
    }

    protected function getStats(): array
    {
        $user = Auth::user();
        $pending = DashboardData::pendingForAdmin($user);
        $masters = $pending['categories'] + $pending['items'] + $pending['suppliers'];
        $low = DashboardData::lowStockCount();

        return [
            Stat::make('Active items', number_format(DashboardData::itemCount()))->icon(Heroicon::OutlinedCube),
            Stat::make('Stock valuation', '₹ '.number_format((float) DashboardData::stockValuation($user), 2))
                ->description('At weighted average cost')->icon(Heroicon::OutlinedBanknotes),
            Stat::make('Low stock alerts', number_format($low))
                ->description($low ? 'At or below minimum stock' : 'All items above minimum')
                ->color($low ? 'warning' : 'success')->icon(Heroicon::OutlinedExclamationTriangle),
            Stat::make('Master approvals pending', number_format($masters))
                ->description("{$pending['categories']} categories · {$pending['items']} items · {$pending['suppliers']} suppliers")
                ->color($masters ? 'warning' : 'success')->icon(Heroicon::OutlinedClipboardDocumentCheck),
            Stat::make('Supplier Returns pending', number_format($pending['supplier_returns']))
                ->color($pending['supplier_returns'] ? 'warning' : 'success')->icon(Heroicon::OutlinedTruck),
            Stat::make('Stock Verifications pending', number_format($pending['stock_verifications']))
                ->color($pending['stock_verifications'] ? 'warning' : 'success')->icon(Heroicon::OutlinedClipboardDocumentCheck),
        ];
    }
}
