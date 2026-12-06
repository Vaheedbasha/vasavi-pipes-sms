<?php

namespace App\Filament\Widgets\Analytics;

use App\Services\Analytics\AnalyticsFilters;
use App\Services\Analytics\ConsumptionAnalytics;
use App\Support\FinancialYear;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Auth;

/** One card per compared year with the change against the previous year shown. */
class FyKpisWidget extends StatsOverviewWidget
{
    use InteractsWithPageFilters;

    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected function getColumns(): int|array|null
    {
        return ['default' => 1, 'md' => 2, 'xl' => 3];
    }

    protected function getStats(): array
    {
        $user = Auth::user();
        $f = AnalyticsFilters::fromArray($this->pageFilters);
        $years = $f->compare !== [] ? $f->compare : [FinancialYear::current(), FinancialYear::current() - 1, FinancialYear::current() - 2];
        sort($years);
        $svc = new ConsumptionAnalytics($user);

        $stats = [];
        $prev = null;
        foreach ($years as $fy) {
            $k = $svc->kpis($f->withRange(...FinancialYear::range($fy)));
            $cur = $user->isAdmin() ? (float) $k['net_value'] : (float) $k['vouchers'];

            $stat = Stat::make(FinancialYear::label($fy), $user->isAdmin() ? '₹ '.number_format($cur, 2) : $k['vouchers'].' vouchers')
                ->description($user->isAdmin() ? 'Net consumption' : 'Outward vouchers')->icon('heroicon-o-calendar-days');

            if ($prev !== null && $prev > 0) {
                $pct = ($cur - $prev) / $prev * 100;
                $stat->description(sprintf('%s%.1f%% vs previous year', $pct >= 0 ? '▲ +' : '▼ ', $pct))->color($pct > 0 ? 'warning' : 'success');
            }
            $stats[] = $stat;
            $prev = $cur;
        }

        return $stats;
    }
}
