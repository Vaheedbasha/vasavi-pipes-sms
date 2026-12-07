<?php

namespace App\Filament\Widgets\Analytics;

use App\Services\Analytics\AnalyticsFilters;
use Filament\Support\RawJs;

class VerificationCategoryChart extends VerificationChart
{
    /** Hidden when the filters already narrow this chart's dimension to a single value. */
    public static function relevantFor(AnalyticsFilters $f): bool
    {
        return ! $f->categoryId && ! $f->itemId;
    }

    protected function getType(): string
    {
        return 'bar';
    }

    public function getHeading(): string
    {
        return 'Shortage vs Excess by Category';
    }

    public function getDescription(): ?string
    {
        $m = $this->vmetric();

        return $this->isAdmin() ? 'Adjustment value after approved verifications' : 'Quantity in '.($m['unit'] ?: 'UOM');
    }

    protected function getData(): array
    {
        $m = $this->vmetric();
        $rows = $this->verification()->byCategory($m['filters']);
        [$sk, $ek] = $this->isAdmin() ? ['shortage_value', 'excess_value'] : ['shortage_qty', 'excess_qty'];
        $rows = $rows->filter(fn ($r) => (float) $r[$sk] > 0 || (float) $r[$ek] > 0)->values();

        if ($rows->isEmpty()) {
            return $this->emptyChart();
        }

        return [
            'datasets' => [
                ['label' => 'Shortage', 'data' => $rows->map(fn ($r) => (float) $r[$sk])->all(), 'backgroundColor' => '#B42318', 'borderRadius' => 4],
                ['label' => 'Excess', 'data' => $rows->map(fn ($r) => (float) $r[$ek])->all(), 'backgroundColor' => '#15803D', 'borderRadius' => 4],
            ],
            'labels' => $rows->pluck('label')->all(),
        ];
    }

    protected function getOptions(): RawJs
    {
        $m = $this->vmetric();

        return $this->axisOptions(['xTitle' => 'Category', 'yTitle' => $m['axis'], 'currency' => $m['currency'], 'unit' => $m['unit'], 'legend' => true]);
    }
}
