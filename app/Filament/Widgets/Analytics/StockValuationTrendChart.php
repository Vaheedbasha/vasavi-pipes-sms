<?php

namespace App\Filament\Widgets\Analytics;

use Carbon\CarbonImmutable;
use Filament\Support\RawJs;
use Illuminate\Support\Facades\Auth;

/** Month-end stock value from the ledger. Admin only. */
class StockValuationTrendChart extends StockChart
{
    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return Auth::user()?->isAdmin() ?? false;
    }

    protected function getType(): string
    {
        return 'line';
    }

    public function getHeading(): string
    {
        return 'Stock Valuation Trend';
    }

    public function getDescription(): ?string
    {
        return 'Month-end stock value from the ledger (all movements, including adjustments)';
    }

    protected function getData(): array
    {
        $rows = $this->stock()->valuationTrend($this->filters());

        if ($rows->isEmpty()) {
            return $this->emptyChart();
        }

        return [
            'datasets' => [['label' => 'Stock value', 'data' => $rows->map(fn ($r) => (float) $r['value'])->all(), 'borderColor' => '#15803D', 'backgroundColor' => 'rgba(21,128,61,.12)', 'fill' => true, 'tension' => 0.3, 'pointRadius' => 4]],
            'labels' => $rows->map(fn ($r) => CarbonImmutable::createFromFormat('!Y-m', $r['month'])->format('M Y'))->all(),
        ];
    }

    protected function getOptions(): RawJs
    {
        return $this->axisOptions(['xTitle' => 'Month end', 'yTitle' => 'Stock value (₹)', 'currency' => true, 'labels' => false]);
    }
}
