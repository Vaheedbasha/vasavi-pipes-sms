<?php

namespace App\Filament\Widgets\Analytics;

use App\Services\Analytics\AnalyticsFilters;
use App\Services\Analytics\StockAnalytics;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Auth;

class StockKpisWidget extends StatsOverviewWidget
{
    use InteractsWithPageFilters;

    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected function getColumns(): int|array|null
    {
        return ['default' => 1, 'md' => 2, '2xl' => 4];
    }

    protected function getStats(): array
    {
        $user = Auth::user();
        $k = (new StockAnalytics($user))->kpis(AnalyticsFilters::fromArray($this->pageFilters));

        $stats = [];
        if ($user->isAdmin()) {
            $stats[] = Stat::make('Current stock value', '₹ '.number_format((float) $k['stock_value'], 2))->description('At weighted average cost')->color('primary')->icon('heroicon-o-banknotes');
        }

        return array_merge($stats, [
            Stat::make('Active items', (string) $k['items'])->icon('heroicon-o-cube'),
            Stat::make('Low stock', (string) $k['low'])->description('At or below minimum')->color($k['low'] > 0 ? 'warning' : 'success')->icon('heroicon-o-exclamation-triangle'),
            Stat::make('Out of stock', (string) $k['out'])->description('Items with a minimum and zero stock')->color($k['out'] > 0 ? 'danger' : 'success')->icon('heroicon-o-no-symbol'),
        ]);
    }
}
