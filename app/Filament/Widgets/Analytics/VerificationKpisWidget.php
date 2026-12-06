<?php

namespace App\Filament\Widgets\Analytics;

use App\Services\Analytics\AnalyticsFilters;
use App\Services\Analytics\VerificationAnalytics;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Auth;

class VerificationKpisWidget extends StatsOverviewWidget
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
        $k = (new VerificationAnalytics($user))->kpis($f);

        $stats = [
            Stat::make('Count accuracy', $k['accuracy'] === null ? '—' : $k['accuracy'].'%')->description($k['counted'].' lines counted in '.$k['verifications'].' verification(s)')
                ->color($k['accuracy'] === null || $k['accuracy'] >= 95 ? 'success' : 'warning')->icon('heroicon-o-clipboard-document-check'),
            Stat::make('Discrepancies', (string) $k['discrepancies'])->description($k['shortage_lines'].' shortage · '.$k['excess_lines'].' excess')->color($k['discrepancies'] > 0 ? 'warning' : 'success')->icon('heroicon-o-exclamation-triangle'),
        ];
        if ($user->isAdmin()) {
            $stats[] = Stat::make('Shortage value', '₹ '.number_format((float) $k['shortage_value'], 2))->description('Stock lost on adjustment')->color('danger')->icon('heroicon-o-arrow-trending-down');
            $stats[] = Stat::make('Excess value', '₹ '.number_format((float) $k['excess_value'], 2))->description('Net: ₹ '.number_format((float) $k['net_value'], 2))->color('success')->icon('heroicon-o-arrow-trending-up');
        }

        return $stats;
    }
}
