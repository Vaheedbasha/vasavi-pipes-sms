<?php

namespace App\Reports;

use App\Models\User;
use App\Services\ConsumptionReport;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;
use LogicException;

/**
 * Consumption reports (Department / Machine / Item / Month-wise / Year-month / Financial year).
 * Backed by App\Services\ConsumptionReport, so the net-consumption rules live in one place. Admin-only.
 */
class ConsumptionGroupReport extends Report
{
    /**
     * @param  array<string, string>  $labelColumns  row key => column label
     */
    public function __construct(
        private readonly string $reportKey,
        private readonly string $reportTitle,
        private readonly string $reportDescription,
        private readonly string $group,
        private readonly array $labelColumns,
    ) {}

    public function key(): string
    {
        return $this->reportKey;
    }

    public function title(): string
    {
        return $this->reportTitle;
    }

    public function description(): string
    {
        return $this->reportDescription;
    }

    public function adminOnly(): bool
    {
        return true;
    }

    public function filterKeys(): array
    {
        return ['period', 'department_id', 'machine_id', 'category_id', 'item_id'];
    }

    protected function definitions(): array
    {
        $columns = [];
        foreach ($this->labelColumns as $key => $label) {
            $columns[$key] = ['label' => $label, 'expr' => $key, 'searchable' => true];
        }

        return $columns + [
            'outward_qty' => ['label' => 'Qty issued', 'expr' => 'outward_qty', 'type' => 'qty'],
            'outward_value' => ['label' => 'Outward value', 'expr' => 'outward_value', 'type' => 'money', 'admin' => true],
            'return_value' => ['label' => 'Returns', 'expr' => 'return_value', 'type' => 'money', 'admin' => true],
            'net_value' => ['label' => 'Net consumption', 'expr' => 'net_value', 'type' => 'money', 'admin' => true],
        ];
    }

    /** @return Collection<int, array<string, mixed>> */
    private function rows(User $user, array $filters, ?string $search, ?string $sortColumn, string $sortDirection): Collection
    {
        $this->authorize($user);

        $rows = ConsumptionReport::run($user, [
            'from' => $filters['from'] ?? null,
            'to' => $filters['to'] ?? null,
            'department_id' => $filters['department_id'] ?? null,
            'machine_id' => $filters['machine_id'] ?? null,
            'category_id' => $filters['category_id'] ?? null,
            'item_id' => $filters['item_id'] ?? null,
        ], $this->group);

        if ($search !== null && trim($search) !== '') {
            $needle = mb_strtolower(trim($search));
            $rows = $rows->filter(fn (array $r) => collect(array_keys($this->labelColumns))
                ->contains(fn (string $k) => str_contains(mb_strtolower((string) ($r[$k] ?? '')), $needle)));
        }

        $columns = $this->columns($user);
        if ($sortColumn !== null && isset($columns[$sortColumn])) {
            $rows = $rows->sortBy(fn (array $r) => is_numeric($r[$sortColumn] ?? null) ? (float) $r[$sortColumn] : (string) ($r[$sortColumn] ?? ''), SORT_REGULAR, strtolower($sortDirection) === 'desc');
        }

        return $rows->values();
    }

    public function paginate(User $user, array $filters, ?string $search, ?string $sortColumn, string $sortDirection, int $page, int $perPage): LengthAwarePaginator
    {
        $rows = $this->rows($user, $filters, $search, $sortColumn, $sortDirection);

        return new LengthAwarePaginator($rows->forPage($page, $perPage)->values(), $rows->count(), $perPage, $page);
    }

    public function cursor(User $user, array $filters, ?string $search = null): LazyCollection
    {
        return LazyCollection::make(fn () => yield from $this->rows($user, $filters, $search, null, 'asc'));
    }

    public function query(User $user, array $filters, ?string $search = null, ?string $sortColumn = null, string $sortDirection = 'asc'): Builder
    {
        throw new LogicException('Consumption reports are computed by ConsumptionReport, not a single query.');
    }

    protected function base(): Builder
    {
        throw new LogicException('Not used.');
    }

    protected function applyFilters(Builder $query, array $filters): void
    {
        throw new LogicException('Not used.');
    }

    protected function defaultOrder(): string
    {
        return '';
    }
}
