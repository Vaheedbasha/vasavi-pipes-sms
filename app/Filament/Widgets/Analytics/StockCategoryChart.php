<?php

namespace App\Filament\Widgets\Analytics;

use App\Services\Analytics\AnalyticsFilters;
use App\Support\ChartPalette;

class StockCategoryChart extends StockChart
{
    /** Hidden when the filters already narrow this chart's dimension to a single value. */
    public static function relevantFor(AnalyticsFilters $f): bool
    {
        return ! $f->categoryId && ! $f->itemId;
    }

    protected function getType(): string
    {
        return 'doughnut';
    }

    public function getHeading(): string
    {
        return $this->isAdmin() ? 'Category-wise Stock Valuation' : 'Items by Category';
    }

    public function getDescription(): ?string
    {
        return $this->isAdmin() ? 'Share of current stock value' : 'Number of active items per category';
    }

    protected function getData(): array
    {
        $rows = $this->stock()->byCategory($this->filters())->filter(fn ($r) => $this->isAdmin() ? (float) $r['value'] > 0 : $r['items'] > 0);

        if ($rows->isEmpty()) {
            return $this->emptyChart();
        }

        return [
            'datasets' => [['data' => $rows->map(fn ($r) => $this->isAdmin() ? (float) $r['value'] : $r['items'])->all(), 'backgroundColor' => ChartPalette::many($rows->pluck('label'))]],
            'labels' => $rows->pluck('label')->all(),
        ];
    }

    protected function getOptions(): array
    {
        return ['maintainAspectRatio' => false, 'plugins' => ['legend' => ['display' => true, 'position' => 'right']], 'scales' => ['x' => ['display' => false], 'y' => ['display' => false]]];
    }
}
