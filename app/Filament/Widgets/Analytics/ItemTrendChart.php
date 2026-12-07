<?php

namespace App\Filament\Widgets\Analytics;

use App\Models\Item;
use App\Services\Analytics\AnalyticsFilters;
use Carbon\CarbonImmutable;
use Filament\Support\RawJs;

/**
 * Base for charts that only make sense once ONE item is selected in the filter bar (month-end stock level, unit cost,
 * purchase rate). With no item filter they are hidden, so the page never shows an empty or meaningless chart.
 */
abstract class ItemTrendChart extends StockChart
{
    protected int|string|array $columnSpan = 'full';

    /** Key in StockAnalytics::itemTrend() rows: qty | cost | rate. */
    abstract protected function key(): string;

    abstract protected function seriesLabel(): string;

    abstract protected function lineColor(): string;

    abstract protected function yTitle(): string;

    abstract protected function money(): bool;

    public static function relevantFor(AnalyticsFilters $f): bool
    {
        return (bool) $f->itemId;
    }

    protected function adminOnly(): bool
    {
        return $this->money();
    }

    public static function canView(): bool
    {
        return true;
    }

    protected function item(): ?Item
    {
        $id = $this->filters()->itemId;

        return $id ? Item::query()->with('uom')->find($id) : null;
    }

    public function getDescription(): ?string
    {
        $item = $this->item();

        return $item ? "{$item->code} – {$item->name}".($this->money() ? ' · ₹ per '.$item->uom?->name : ' · quantity in '.$item->uom?->name) : null;
    }

    protected function getType(): string
    {
        return 'line';
    }

    protected function getData(): array
    {
        if ($this->adminOnly() && ! $this->isAdmin()) {
            return $this->emptyChart();
        }

        $rows = collect($this->stock()->itemTrend($this->filters()));
        $values = $rows->pluck($this->key());

        if ($values->filter(fn ($v) => $v !== null)->isEmpty()) {
            return $this->emptyChart();
        }

        return [
            'datasets' => [[
                'label' => $this->seriesLabel(),
                'data' => $values->map(fn ($v) => $v === null ? null : (float) $v)->all(),
                'borderColor' => $this->lineColor(),
                'backgroundColor' => $this->lineColor().'22',
                'fill' => true,
                'tension' => 0.25,
                'pointRadius' => 4,
                'spanGaps' => true,
            ]],
            'labels' => $rows->map(fn ($r) => CarbonImmutable::createFromFormat('!Y-m', $r['month'])->format('M Y'))->all(),
        ];
    }

    protected function getOptions(): RawJs
    {
        return $this->axisOptions(['xTitle' => 'Month', 'yTitle' => $this->yTitle(), 'currency' => $this->money(), 'labels' => false, 'unit' => $this->money() ? '' : ($this->item()?->uom?->name ?? '')]);
    }
}
