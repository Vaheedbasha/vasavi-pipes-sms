<?php

namespace App\Filament\Widgets\Analytics;

use App\Services\Analytics\AnalyticsFilters;
use App\Services\Analytics\ReturnsAnalytics;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Auth;

class ReturnsKpisWidget extends StatsOverviewWidget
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
        $k = (new ReturnsAnalytics($user))->kpis($f);

        $stats = [Stat::make('Department returns', (string) $k['dept_returns'])->description($f->describe())->icon('heroicon-o-arrow-uturn-left'), Stat::make('Supplier returns', (string) $k['supplier_returns'])->description('Posted (dispatched)')->icon('heroicon-o-truck')];
        if ($user->isAdmin()) {
            $stats[] = Stat::make('Accepted return value', '₹ '.number_format((float) $k['accepted_value'], 2))->description('Restocked from departments')->color('success')->icon('heroicon-o-banknotes');
            $stats[] = Stat::make('Supplier return value', '₹ '.number_format((float) $k['supplier_value'], 2))->description('Dispatched to suppliers')->color('warning')->icon('heroicon-o-banknotes');
        }

        return $stats;
    }
}
