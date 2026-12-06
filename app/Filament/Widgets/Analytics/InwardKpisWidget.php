<?php

namespace App\Filament\Widgets\Analytics;

use App\Services\Analytics\AnalyticsFilters;
use App\Services\Analytics\InwardAnalytics;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Auth;

class InwardKpisWidget extends StatsOverviewWidget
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
        $f = AnalyticsFilters::fromArray($this->pageFilters);
        $k = (new InwardAnalytics($user))->kpis($f);

        $stats = [];
        if ($user->isAdmin()) {
            $stats[] = Stat::make('Inward value', '₹ '.number_format((float) $k['value'], 2))->description($f->describe())->color('primary')->icon('heroicon-o-banknotes');
        }

        return array_merge($stats, [
            Stat::make('Inward vouchers', (string) $k['vouchers'])->icon('heroicon-o-arrow-down-tray'),
            Stat::make('Suppliers', (string) $k['suppliers'])->icon('heroicon-o-truck'),
            Stat::make('Items received', (string) $k['items'])->icon('heroicon-o-cube'),
        ]);
    }
}
