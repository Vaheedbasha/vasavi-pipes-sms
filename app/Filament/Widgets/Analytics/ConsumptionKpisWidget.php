<?php

namespace App\Filament\Widgets\Analytics;

use App\Services\Analytics\AnalyticsFilters;
use App\Services\Analytics\ConsumptionAnalytics;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Auth;

/** KPI cards for the filtered period. Value cards exist for Admin only. */
class ConsumptionKpisWidget extends StatsOverviewWidget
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
        $k = (new ConsumptionAnalytics($user))->kpis($f);
        $inr = fn (string $v) => '₹ '.number_format((float) $v, 2);

        if ($user->isAdmin()) {
            return [
                Stat::make('Net consumption', $inr($k['net_value']))->description($f->describe())->color('primary')->icon('heroicon-o-banknotes'),
                Stat::make('Issued to departments', $inr($k['outward_value']))->description('Outward value')->icon('heroicon-o-arrow-up-tray'),
                Stat::make('Accepted returns', $inr($k['return_value']))->description('Reduces consumption')->color('success')->icon('heroicon-o-arrow-uturn-left'),
                Stat::make('Activity', $k['vouchers'].' vouchers')->description($k['departments'].' departments · '.$k['items'].' items')->icon('heroicon-o-clipboard-document-list'),
            ];
        }

        return [
            Stat::make('Outward vouchers', (string) $k['vouchers'])->description($f->describe())->color('primary')->icon('heroicon-o-arrow-up-tray'),
            Stat::make('Departments served', (string) $k['departments'])->icon('heroicon-o-building-office-2'),
            Stat::make('Items issued', (string) $k['items'])->icon('heroicon-o-cube'),
        ];
    }
}
