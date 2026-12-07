<?php

namespace App\Filament\Widgets\Analytics;

use App\Services\Analytics\AnalyticsFilters;
use App\Support\ChartPalette;

class InwardCategoryChart extends InwardChart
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
        return 'Category-wise Inward';
    }

    public function getDescription(): ?string
    {
        return 'Share of inward '.($this->isAdmin() ? 'value' : 'quantity').$this->metric()['suffix'];
    }

    protected function getData(): array
    {
        $m = $this->metric();
        $rows = $this->inward()->grouped('category', $m['filters'])->filter(fn ($r) => (float) $r[$m['key']] > 0);

        if ($rows->isEmpty()) {
            return $this->emptyChart();
        }

        return ['datasets' => [['data' => $rows->map(fn ($r) => (float) $r[$m['key']])->all(), 'backgroundColor' => ChartPalette::many($rows->pluck('label'))]], 'labels' => $rows->pluck('label')->all()];
    }

    protected function getOptions(): array
    {
        return ['maintainAspectRatio' => false, 'plugins' => ['legend' => ['display' => true, 'position' => 'right']], 'scales' => ['x' => ['display' => false], 'y' => ['display' => false]]];
    }
}
