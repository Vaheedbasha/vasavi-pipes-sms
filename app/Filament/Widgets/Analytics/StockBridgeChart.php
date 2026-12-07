<?php

namespace App\Filament\Widgets\Analytics;

use Filament\Support\RawJs;
use Illuminate\Support\Facades\Auth;

/**
 * Stock value bridge for the period (waterfall): Opening → loaded opening stock → Inward → Dept returns → Outward →
 * Supplier returns → Adjustments → Closing. Explains why outward can exceed inward (it draws on opening stock).
 * Admin only (₹ — quantities cannot be added across UOMs). Store-level: department/machine filters do not apply.
 */
class StockBridgeChart extends StockChart
{
    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return Auth::user()?->isAdmin() ?? false;
    }

    protected function getType(): string
    {
        return 'bar';
    }

    public function getHeading(): string
    {
        return 'Stock Value Bridge: Opening to Closing';
    }

    public function getDescription(): ?string
    {
        return 'How stock value moved in the period: what came in, what went out, and what is left (₹). Store-level view.';
    }

    protected function getData(): array
    {
        $b = $this->stock()->bridge($this->filters());
        if ($b === []) {
            return $this->emptyChart();
        }

        $steps = [
            'opening_loaded' => 'Opening loaded',
            'inward' => 'Inward',
            'department_return' => 'Dept returns',
            'outward' => 'Outward',
            'supplier_return' => 'Supplier returns',
            'adjustments' => 'Adjustments',
        ];

        $labels = ['Opening stock'];
        $data = [[0.0, (float) $b['opening']]];
        $colors = ['#2457C5'];
        $texts = [$this->compact((float) $b['opening'])];
        $running = (float) $b['opening'];

        foreach ($steps as $key => $label) {
            $delta = (float) $b[$key];
            if (abs($delta) < 0.005) {
                continue;
            }
            $labels[] = $label;
            $data[] = [$running, $running + $delta];
            $colors[] = $delta >= 0 ? '#15803D' : '#B45309';
            $texts[] = ($delta >= 0 ? '+' : '−').$this->compact(abs($delta));
            $running += $delta;
        }

        $labels[] = 'Closing stock';
        $data[] = [0.0, (float) $b['closing']];
        $colors[] = '#2457C5';
        $texts[] = $this->compact((float) $b['closing']);

        if (count($labels) <= 2 && (float) $b['opening'] == 0.0 && (float) $b['closing'] == 0.0) {
            return $this->emptyChart();
        }

        return [
            'datasets' => [['label' => 'Stock value', 'data' => $data, 'backgroundColor' => $colors, 'borderRadius' => 4, 'valueText' => $texts]],
            'labels' => $labels,
        ];
    }

    private function compact(float $v): string
    {
        return '₹ '.match (true) {
            $v >= 10000000 => round($v / 10000000, 2).' Cr',
            $v >= 100000 => round($v / 100000, 2).' L',
            $v >= 1000 => round($v / 1000, 1).'K',
            default => number_format($v, 0),
        };
    }

    protected function getOptions(): RawJs
    {
        return $this->axisOptions(['xTitle' => 'Movement', 'yTitle' => 'Stock value (₹)', 'currency' => true]);
    }
}
