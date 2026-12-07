<?php

namespace App\Filament\Widgets\Analytics;

use App\Services\Analytics\AnalyticsFilters;
use Filament\Support\RawJs;

class VerificationItemChart extends VerificationChart
{
    /** Hidden when the filters already narrow this chart's dimension to a single value. */
    public static function relevantFor(AnalyticsFilters $f): bool
    {
        return ! $f->itemId;
    }

    protected function getType(): string
    {
        return 'bar';
    }

    public function getHeading(): string
    {
        return 'Largest Item Adjustments';
    }

    public function getDescription(): ?string
    {
        return 'Top 10 items; red = shortage, green = excess';
    }

    protected function getData(): array
    {
        $m = $this->vmetric();
        $rows = $this->verification()->topItems($m['filters']);

        if ($rows->isEmpty()) {
            return $this->emptyChart();
        }

        $val = fn ($r) => (float) ($this->isAdmin() ? $r['adjustment'] : $r['variance']);

        return [
            'datasets' => [[
                'label' => $this->isAdmin() ? 'Adjustment value' : 'Variance',
                'data' => $rows->map($val)->all(),
                'extra' => $rows->map(fn ($r) => 'Variance '.$r['variance'].' '.$r['uom'].' over '.$r['counts'].' count(s)')->all(),
                'backgroundColor' => $rows->map(fn ($r) => $val($r) < 0 ? '#B42318' : '#15803D')->all(),
                'borderRadius' => 4,
            ]],
            'labels' => $rows->pluck('label')->all(),
        ];
    }

    protected function getOptions(): RawJs
    {
        $m = $this->vmetric();

        return $this->axisOptions(['horizontal' => true, 'xTitle' => 'Item', 'yTitle' => $m['axis'].' — negative = shortage', 'currency' => $m['currency'], 'unit' => $m['unit']]);
    }
}
