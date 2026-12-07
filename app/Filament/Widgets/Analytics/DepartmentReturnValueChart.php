<?php

namespace App\Filament\Widgets\Analytics;

use App\Services\Analytics\AnalyticsFilters;
use App\Support\ChartPalette;
use Filament\Support\RawJs;
use Illuminate\Support\Facades\Auth;

/** Value of accepted Department returns (valued at the original Outward cost). Admin only. */
class DepartmentReturnValueChart extends ReturnsChart
{
    public static function canView(): bool
    {
        return Auth::user()?->isAdmin() ?? false;
    }

    /** Hidden when the filters already narrow this chart's dimension to a single value. */
    public static function relevantFor(AnalyticsFilters $f): bool
    {
        return ! $f->departmentId;
    }

    protected function getType(): string
    {
        return 'bar';
    }

    public function getHeading(): string
    {
        return 'Department Return Value Comparison';
    }

    public function getDescription(): ?string
    {
        return 'Accepted returns valued at the original Outward cost';
    }

    protected function getData(): array
    {
        $rows = $this->returns()->departmentReturns($this->filters())->filter(fn ($r) => (float) $r['value'] > 0)->values();

        if ($rows->isEmpty()) {
            return $this->emptyChart();
        }

        return ['datasets' => [['label' => 'Accepted return value', 'data' => $rows->map(fn ($r) => (float) $r['value'])->all(), 'backgroundColor' => ChartPalette::many($rows->pluck('label')), 'borderRadius' => 4]], 'labels' => $rows->pluck('label')->all()];
    }

    protected function getOptions(): RawJs
    {
        return $this->axisOptions(['xTitle' => 'Department', 'yTitle' => 'Accepted return value (₹)', 'currency' => true]);
    }
}
