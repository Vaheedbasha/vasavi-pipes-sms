<?php

namespace App\Filament\Widgets\Analytics;

use App\Services\Analytics\InwardAnalytics;
use App\Support\FinancialYear;
use Filament\Support\RawJs;

/** Annual inward vs issued vs net consumption (Admin, ₹) or voucher counts (everyone else). */
class FyAnnualChart extends FyChart
{
    protected function getType(): string
    {
        return 'bar';
    }

    public function getHeading(): string
    {
        return 'Annual Inward and Outward Trend';
    }

    public function getDescription(): ?string
    {
        return $this->isAdmin() ? 'Value received, issued to departments, and net consumption per financial year (₹)' : 'Posted vouchers per financial year';
    }

    protected function getData(): array
    {
        $f = $this->filters();
        $svc = $this->analytics();
        $inward = new InwardAnalytics(auth()->user());
        $years = $this->fys();

        $inK = $outK = $netK = [];
        foreach ($years as $fy) {
            $yf = $this->forYear($f, $fy);
            $c = $svc->kpis($yf);
            $i = $inward->kpis($yf);
            if ($this->isAdmin()) {
                $inK[] = (float) $i['value'];
                $outK[] = (float) $c['outward_value'];
                $netK[] = (float) $c['net_value'];
            } else {
                $inK[] = $i['vouchers'];
                $outK[] = $c['vouchers'];
            }
        }

        if (array_sum($inK) + array_sum($outK) == 0) {
            return $this->emptyChart();
        }

        $datasets = [
            ['label' => $this->isAdmin() ? 'Inward value' : 'Inward vouchers', 'data' => $inK, 'backgroundColor' => '#15803D', 'borderRadius' => 4],
            ['label' => $this->isAdmin() ? 'Issued (Outward) value' : 'Outward vouchers', 'data' => $outK, 'backgroundColor' => '#F28C28', 'borderRadius' => 4],
        ];
        if ($this->isAdmin()) {
            $datasets[] = ['label' => 'Net consumption', 'data' => $netK, 'backgroundColor' => '#2457C5', 'borderRadius' => 4];
        }

        return ['datasets' => $datasets, 'labels' => array_map(fn ($y) => FinancialYear::label($y), $years)];
    }

    protected function getOptions(): RawJs
    {
        return $this->axisOptions(['xTitle' => 'Financial year', 'yTitle' => $this->isAdmin() ? 'Value (₹)' : 'Vouchers', 'currency' => $this->isAdmin(), 'legend' => true]);
    }
}
