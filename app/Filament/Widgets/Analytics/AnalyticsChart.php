<?php

namespace App\Filament\Widgets\Analytics;

use App\Services\Analytics\AnalyticsFilters;
use App\Services\Analytics\ConsumptionAnalytics;
use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Illuminate\Support\Facades\Auth;

/**
 * Base class for analytics charts. They read the page's filter form, so charts, KPI cards and tables always
 * show the same filtered data. Admin sees value (₹); everyone else sees quantity within ONE UOM.
 */
abstract class AnalyticsChart extends ChartWidget
{
    use InteractsWithPageFilters;

    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected ?string $maxHeight = '360px';

    protected int|string|array $columnSpan = ['default' => 'full', 'xl' => 1];

    /** Horizontal bar charts grow with their row count so every label stays readable; others use the default height. */
    protected function getMaxHeight(): ?string
    {
        try {
            $options = $this->getOptions();
            if (! $options instanceof RawJs || ! str_contains((string) $options, "indexAxis: 'y'")) {
                return $this->maxHeight;
            }

            return max(300, count($this->getData()['labels'] ?? []) * 54 + 130).'px';
        } catch (\Throwable) {
            return $this->maxHeight;
        }
    }

    /** False when the current filters make this chart pointless (e.g. a per-department chart with one department chosen). */
    public static function relevantFor(AnalyticsFilters $f): bool
    {
        return true;
    }

    protected function filters(): AnalyticsFilters
    {
        return AnalyticsFilters::fromArray($this->pageFilters);
    }

    protected function analytics(): ConsumptionAnalytics
    {
        return new ConsumptionAnalytics(Auth::user());
    }

    protected function isAdmin(): bool
    {
        return Auth::user()?->isAdmin() ?? false;
    }

    /** UOMs with activity in this chart's domain (consumption by default; subclasses override). @return array<int, string> */
    protected function uomOptions(AnalyticsFilters $f): array
    {
        return $this->analytics()->uomOptions($f);
    }

    /** UOM used by quantity charts: the selected one, else the most active in the filtered data. @return array{0: ?int, 1: string} */
    protected function quantityUom(): array
    {
        $f = $this->filters();
        $options = $this->uomOptions($f);
        $id = ($f->uomId && isset($options[$f->uomId])) ? $f->uomId : (array_key_first($options) ?: null);

        return [$id, $id ? $options[$id] : ''];
    }

    /**
     * The metric this user may see: value in ₹ for Admin, otherwise quantity in a single UOM.
     *
     * @return array{key: string, filters: AnalyticsFilters, currency: bool, unit: string, axis: string, suffix: string}
     */
    protected function metric(): array
    {
        if ($this->isAdmin()) {
            return ['key' => 'net_value', 'filters' => $this->filters(), 'currency' => true, 'unit' => '', 'axis' => 'Net consumption value (₹)', 'suffix' => ''];
        }

        [$uomId, $uom] = $this->quantityUom();

        return ['key' => 'net_qty', 'filters' => $this->filters()->withUom($uomId), 'currency' => false, 'unit' => $uom, 'axis' => 'Net quantity consumed ('.($uom ?: 'UOM').')', 'suffix' => $uom ? ' — in '.$uom : ''];
    }

    protected function emptyChart(): array
    {
        return ['datasets' => [['data' => []]], 'labels' => []];
    }

    /**
     * @param  array<string, mixed>  $o  xTitle, yTitle, currency(bool), horizontal(bool), stacked(bool), legend(bool), labels(bool), extraTooltip(bool)
     */
    protected function axisOptions(array $o): RawJs
    {
        $cur = $o['currency'] ?? false;
        $horizontal = $o['horizontal'] ?? false;
        $valueAxis = $horizontal ? 'x' : 'y';
        $catAxis = $horizontal ? 'y' : 'x';
        // Single-quoted JS literals only: the options end up inside a double-quoted HTML attribute.
        $j = fn ($v) => is_bool($v) ? ($v ? 'true' : 'false') : "'".str_replace(['\\', "'"], ['\\\\', "\'"], (string) $v)."'";

        $fmtTick = $cur
            ? "(v) => '₹ ' + new Intl.NumberFormat('en-IN', { notation: 'compact', maximumFractionDigits: 1 }).format(v)"
            : "(v) => new Intl.NumberFormat('en-IN', { maximumFractionDigits: 2 }).format(v)";
        $fmtTip = $cur
            ? "'₹ ' + Number(v).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })"
            : "Number(v).toLocaleString('en-IN', { maximumFractionDigits: 2 })";
        $unit = $j($o['unit'] ?? '');
        $stacked = ($o['stacked'] ?? false) ? 'true' : 'false';

        return RawJs::make(<<<JS
        {
            indexAxis: {$j($horizontal ? 'y' : 'x')},
            maintainAspectRatio: false,
            layout: { padding: { top: 18, right: 28 } },
            plugins: {
                legend: { display: {$j($o['legend'] ?? false)}, position: 'bottom' },
                valueLabels: { display: {$j($o['labels'] ?? true)}, currency: {$j($cur)} },
                tooltip: {
                    callbacks: {
                        label: (ctx) => {
                            const v = Array.isArray(ctx.raw) ? (ctx.raw[1] - ctx.raw[0]) : ctx.raw;
                            return (ctx.dataset.label ? ctx.dataset.label + ': ' : '') + ({$fmtTip}) + ({$unit} ? ' ' + {$unit} : '');
                        },
                        afterLabel: (ctx) => (ctx.dataset.extra && ctx.dataset.extra[ctx.dataIndex]) ? ctx.dataset.extra[ctx.dataIndex] : '',
                    },
                },
            },
            scales: {
                {$catAxis}: { stacked: {$stacked}, title: { display: {$j(! $horizontal)}, text: {$j($o['xTitle'] ?? '')}, font: { weight: '600' } }, grid: { display: false }, ticks: { autoSkip: false, maxRotation: 0, callback: function (v) { const l = String(this.getLabelForValue(v)); const limit = {$j($horizontal)} ? 24 : 14; const out = []; let line = ''; l.split(' ').forEach((w) => { if ((line + ' ' + w).trim().length > limit && line) { out.push(line); line = w; } else { line = (line + ' ' + w).trim(); } }); out.push(line); return out.length > 3 ? [out[0], out[1], out[2].slice(0, limit - 1) + '…'] : out; } } },
                {$valueAxis}: { stacked: {$stacked}, beginAtZero: true, title: { display: true, text: {$j($o['yTitle'] ?? '')}, font: { weight: '600' } }, ticks: { callback: {$fmtTick} } },
            },
        }
        JS);
    }
}
