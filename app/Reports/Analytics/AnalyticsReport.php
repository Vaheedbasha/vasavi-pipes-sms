<?php

namespace App\Reports\Analytics;

use App\Models\User;
use App\Services\Analytics\AnalyticsContext;
use App\Services\Analytics\AnalyticsFilters;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * One analytics page as plain data: headline figures, charts and a supporting table. The screen and the Excel/PDF
 * exports are both drawn from this, so they always agree. Money is produced for Admin only; everyone else gets
 * quantities within a single UOM (the services never select money for them).
 *
 * A chart is: key, title, description, type (bar|line|pie|doughnut), labels, datasets [label, data, extra?],
 * format (number|currency|percent), horizontal, colors?. A KPI is: label, value, note, tone?.
 */
abstract class AnalyticsReport
{
    /** @return array<string, class-string<AnalyticsReport>> */
    public const PAGES = [
        'stock' => StockAnalysisReport::class,
        'inward' => InwardAnalysisReport::class,
        'consumption' => ConsumptionAnalysisReport::class,
        'financial-year' => FinancialYearReport::class,
    ];

    public static function find(string $key): ?self
    {
        $class = self::PAGES[$key] ?? null;

        return $class ? new $class : null;
    }

    abstract public function key(): string;

    abstract public function title(): string;

    abstract public function description(): string;

    /** Filter fields this page shows (fy, from, to, department, machine, category, item, supplier, uom, compare). @return list<string> */
    abstract public function filterKeys(): array;

    /** @return list<array{label: string, value: string, note: string, tone?: string}> */
    abstract public function kpis(User $user, AnalyticsFilters $f): array;

    /** @return list<array<string, mixed>> */
    abstract public function charts(User $user, AnalyticsFilters $f): array;

    abstract public function tableTitle(User $user): string;

    /** Heading above the table for the current filters (a report may regroup its table). */
    public function tableHeading(User $user, AnalyticsFilters $f): string
    {
        return $this->tableTitle($user);
    }

    /** @return list<array{key: string, label: string, type: string, sortable: bool}> type: text|qty|money|date|percent */
    abstract public function tableColumns(User $user, AnalyticsFilters $f): array;

    /** Table columns whose text opens an item or supplier pop-up: column key => kind. @return array<string, string> */
    public function tableLinks(): array
    {
        return [];
    }

    abstract public function tablePage(User $user, AnalyticsFilters $f, ?string $search, ?string $sort, string $dir, int $page, int $perPage): LengthAwarePaginator;

    /** Pre-selected financial years for the compare field. @return list<int> */
    public function defaultCompare(): array
    {
        return [];
    }

    /** @param  array<string, mixed>  $filters  raw page filter state
     * @return array{title: string, filters: string, kpis: list<array<string, mixed>>, charts: list<array<string, mixed>>} */
    public function build(User $user, array $filters): array
    {
        $f = AnalyticsFilters::fromArray($filters);
        $this->scopeParts = AnalyticsContext::parts($filters);

        return [
            'title' => $this->title(),
            'filters' => AnalyticsContext::line($filters),
            'kpis' => $this->kpis($user, $f),
            'charts' => array_values(array_filter($this->charts($user, $f))),
        ];
    }

    /** What the current filters pin (Period, Department, Item, ...): every chart is labelled with it. @var list<array{label: string, value: string}> */
    protected array $scopeParts = [];

    /** One chart, or null when there is nothing honest to draw. @param list<string|int> $labels @param list<array<string, mixed>> $datasets @param array<string, mixed> $options */
    protected function chart(string $key, string $title, string $description, string $type, array $labels, array $datasets, array $options = []): ?array
    {
        // A chart of nothing but zeros is dropped, unless the zeros are the message (e.g. items that are all out of stock).
        if (! ($options['keepZero'] ?? false)) {
            $datasets = array_values(array_filter($datasets, fn ($d) => collect($d['data'] ?? [])->contains(fn ($v) => $v !== null && (float) $v != 0.0)));
        }
        if ($labels === [] || $datasets === []) {
            return null;
        }

        // A share chart only shows the slices that exist; a pie of one slice is not a chart.
        if (in_array($type, ['pie', 'doughnut'], true) && count($datasets) === 1) {
            $keep = array_keys(array_filter(array_values($datasets[0]['data']), fn ($v) => (float) $v > 0));
            $labels = array_map(fn ($i) => array_values($labels)[$i], $keep);
            foreach (['data', 'extra', 'colors'] as $field) {
                if (isset($datasets[0][$field])) {
                    $datasets[0][$field] = array_map(fn ($i) => array_values($datasets[0][$field])[$i], $keep);
                }
            }
            if (isset($options['colors'])) {
                $options['colors'] = array_map(fn ($i) => array_values($options['colors'])[$i], $keep);
            }
        }

        // A breakdown of one thing (a single bar or slice) says nothing a headline figure does not: drop it.
        if (! ($options['single'] ?? false) && $type !== 'line' && count($labels) < 2 && count($datasets) < 2) {
            return null;
        }

        // Every pinned filter names the chart's subject, so the chart says what it is about wherever it is shown (screen, PDF, Excel).
        $pinned = array_values(array_filter($this->scopeParts, fn ($p) => ! in_array($p['label'], ['Period', 'Compared'], true)));
        $subject = implode(' · ', array_map(fn ($p) => $p['value'], $pinned));
        $scope = implode(' · ', array_map(fn ($p) => "{$p['label']}: {$p['value']}", $this->scopeParts));

        // A long list of names is easier to read as horizontal bars.
        $horizontal = $options['horizontal'] ?? ($type === 'bar' && count($labels) > 8 && ! ($options['vertical'] ?? false));

        return [
            'key' => $key,
            'title' => $subject !== '' ? "{$title} — {$subject}" : $title,
            'description' => $description,
            'scope' => $scope,
            'links' => $options['links'] ?? null,
            'type' => $type,
            'labels' => array_map('strval', array_values($labels)),
            'datasets' => $datasets,
            'format' => $options['format'] ?? 'number',
            'horizontal' => $horizontal,
            'colors' => $options['colors'] ?? null,
        ];
    }

    /** The UOM quantity charts use: the one chosen in the filter, else the most active. @param array<int, string> $options uom id => name @return array{0: ?int, 1: string} */
    protected function quantityUom(array $options, AnalyticsFilters $f): array
    {
        // A UOM chosen on purpose is honoured even when no item uses it, so the charts go empty with the table instead of showing another unit.
        $id = $f->uomId ?: (array_key_first($options) ?: null);

        return [$id, $id ? ($options[$id] ?? '') : ''];
    }

    protected function money(string|float|null $value): string
    {
        return '₹'.number_format((float) $value, 2);
    }

    /** Fills every month between the first and last key so a trend never skips a month. @param Collection<string, array<string, mixed>> $rows keyed Y-m @return list<CarbonImmutable> */
    protected function monthSpan(Collection ...$sets): array
    {
        $keys = collect($sets)->flatMap(fn (Collection $c) => $c->keys())->sort()->values();
        if ($keys->isEmpty()) {
            return [];
        }

        $months = [];
        for ($d = CarbonImmutable::createFromFormat('!Y-m', $keys->first()); $d <= CarbonImmutable::createFromFormat('!Y-m', $keys->last()); $d = $d->addMonth()) {
            $months[] = $d;
        }

        return $months;
    }

    /** @param  list<array<string, mixed>>  $rows */
    protected function paginateArray(array $rows, int $page, int $perPage): LengthAwarePaginator
    {
        return new LengthAwarePaginator(array_slice($rows, ($page - 1) * $perPage, $perPage), count($rows), $perPage, $page, ['path' => request()->url()]);
    }

    /** @param  array<string, array{label: string, type: string, sortable: bool, searchable: bool}>  $columns @return list<array{key: string, label: string, type: string, sortable: bool}> */
    protected function columnList(array $columns): array
    {
        return collect($columns)->map(fn ($c, $k) => ['key' => $k, 'label' => $c['label'], 'type' => $c['type'], 'sortable' => $c['sortable']])->values()->all();
    }
}
