<?php

namespace App\Filament\Widgets\Analytics;

use App\Services\Analytics\AnalyticsFilters;
use App\Services\Analytics\ConsumptionAnalytics;
use App\Services\Analytics\InwardAnalytics;
use App\Services\Analytics\StockAnalytics;
use App\Services\DashboardData;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Auth;

/** Headline numbers across stock, inward, outward and approvals. Admin sees value; everyone else sees counts. */
class OverviewKpisWidget extends StatsOverviewWidget
{
    use InteractsWithPageFilters;

    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected function getColumns(): int|array|null
    {
        return ['default' => 1, 'md' => 3, '2xl' => 3];
    }

    protected function getStats(): array
    {
        $user = Auth::user();
        $f = AnalyticsFilters::fromArray($this->pageFilters);
        $stock = (new StockAnalytics($user))->kpis($f);
        $inward = (new InwardAnalytics($user))->kpis($f);
        $out = (new ConsumptionAnalytics($user))->kpis($f);
        $inr = fn ($v) => '₹ '.number_format((float) $v, 2);

        $stats = [];
        if ($user->isAdmin()) {
            $bridge = (new StockAnalytics($user))->bridge($f);
            $pending = array_sum(DashboardData::pendingForAdmin($user));
            $stats[] = Stat::make('Closing stock value', $inr($bridge['closing'] ?? 0))->description('At the end of the selected period')->color('primary')->icon('heroicon-o-banknotes');
            $stats[] = Stat::make('Inward value', $inr($inward['value']))->description($inward['vouchers'].' vouchers')->color('success')->icon('heroicon-o-arrow-down-tray');
            $stats[] = Stat::make('Net consumption', $inr($out['net_value']))->description('Outward less accepted returns')->icon('heroicon-o-arrow-up-tray');
            $stats[] = Stat::make('Awaiting your approval', (string) $pending)->description('Masters, supplier returns, stock verifications')->color($pending > 0 ? 'warning' : 'success')->icon('heroicon-o-clipboard-document-check');
        } else {
            $stats[] = Stat::make('Active items', (string) $stock['items'])->icon('heroicon-o-cube');
            $stats[] = Stat::make('Inward vouchers', (string) $inward['vouchers'])->color('success')->icon('heroicon-o-arrow-down-tray');
            $stats[] = Stat::make('Outward vouchers', (string) $out['vouchers'])->icon('heroicon-o-arrow-up-tray');
        }

        $stats[] = Stat::make('Low stock', (string) $stock['low'])->description('At or below minimum')->color($stock['low'] > 0 ? 'warning' : 'success')->icon('heroicon-o-exclamation-triangle');
        $stats[] = Stat::make('Out of stock', (string) $stock['out'])->description('Items with a minimum and zero stock')->color($stock['out'] > 0 ? 'danger' : 'success')->icon('heroicon-o-no-symbol');

        return $stats;
    }
}
