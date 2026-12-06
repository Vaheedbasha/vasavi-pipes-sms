<?php

namespace App\Filament\Widgets\Analytics;

use App\Support\FinancialYear;
use Carbon\Carbon;
use Filament\Support\RawJs;

/** Month-by-month consumption laid over the same 12 financial-year months, one line per year. */
class FyMonthlyChart extends FyChart
{
    protected function getType(): string
    {
        return 'line';
    }

    public function getHeading(): string
    {
        return 'Monthly Consumption Comparison';
    }

    public function getDescription(): ?string
    {
        return 'Same financial-year month across years, net '.($this->isAdmin() ? 'value' : 'quantity').$this->metric()['suffix'];
    }

    protected function getData(): array
    {
        $m = $this->metric();
        $svc = $this->analytics();
        $start = FinancialYear::startMonth();

        $datasets = [];
        $any = false;
        foreach (array_values($this->fys()) as $i => $fy) {
            $rows = $svc->grouped('month', $this->forYear($m['filters'], $fy));
            $slots = array_fill(0, 12, 0.0);
            foreach ($rows as $r) {
                $month = (int) substr($r['key'], 5, 2);
                $slots[($month - $start + 12) % 12] += (float) $r[$m['key']];
                $any = true;
            }
            // Months that have not started yet stay empty instead of drawing a misleading zero.
            foreach (array_keys($slots) as $k) {
                if (Carbon::create($fy, $start, 1)->addMonths($k)->isFuture()) {
                    $slots[$k] = null;
                }
            }
            $datasets[] = ['label' => FinancialYear::label($fy), 'data' => $slots, 'borderColor' => $this->seriesColor($i), 'backgroundColor' => $this->seriesColor($i), 'tension' => 0.35, 'pointRadius' => 4];
        }

        if (! $any) {
            return $this->emptyChart();
        }

        return ['datasets' => $datasets, 'labels' => array_map(fn ($k) => date('M', mktime(0, 0, 0, (($start - 1 + $k) % 12) + 1, 1)), range(0, 11))];
    }

    protected function getOptions(): RawJs
    {
        $m = $this->metric();

        return $this->axisOptions(['xTitle' => 'Month of financial year', 'yTitle' => $m['axis'], 'currency' => $m['currency'], 'unit' => $m['unit'], 'legend' => true, 'labels' => false]);
    }
}
