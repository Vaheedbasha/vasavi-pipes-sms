<?php

namespace App\Filament\Widgets;

use App\Services\DashboardData;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Auth;

/** Stores Operator summary: quantities and own work only; no monetary figure is ever computed here. */
class OperatorStatsWidget extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected static bool $isLazy = false;

    protected ?string $pollingInterval = null;

    public static function canView(): bool
    {
        $user = Auth::user();

        return $user !== null && ! $user->isAdmin();
    }

    protected function getStats(): array
    {
        $user = Auth::user();
        $low = DashboardData::lowStockCount();
        $drafts = DashboardData::drafts($user, 50)->count();
        $open = DashboardData::mySubmissions($user)->count();

        return [
            Stat::make('Active items', number_format(DashboardData::itemCount()))->icon(Heroicon::OutlinedCube),
            Stat::make('Low stock items', number_format($low))
                ->description($low ? 'At or below minimum stock' : 'All items above minimum')
                ->color($low ? 'warning' : 'success')->icon(Heroicon::OutlinedExclamationTriangle),
            Stat::make('My draft transactions', number_format($drafts))
                ->description($drafts ? 'Not yet posted to stock' : 'Nothing waiting to be posted')
                ->color($drafts ? 'warning' : 'success')->icon(Heroicon::OutlinedPencilSquare),
            Stat::make('My submissions pending / rejected', number_format($open))
                ->color($open ? 'warning' : 'success')->icon(Heroicon::OutlinedClock),
        ];
    }
}
