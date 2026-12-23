<?php

namespace App\Reports;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\LazyCollection;

/**
 * One report definition: a base query plus a whitelisted column list. Money columns are flagged
 * `admin` and are never selected (so never leave the database) for a Stores Operator.
 *
 * Filter keys understood by the page: period (from/to), category_id, item_id, department_id,
 * machine_id ('none' = Machine Not Specified), supplier_id, status, movement_type, low_stock.
 */
abstract class Report
{
    abstract public function key(): string;

    abstract public function title(): string;

    abstract public function description(): string;

    /** @return list<string> */
    abstract public function filterKeys(): array;

    /**
     * @return array<string, array{label: string, expr: string, type?: string, admin?: bool, sortable?: bool, searchable?: bool}>
     *                                                                                                                            type: text | date | datetime | qty | money
     */
    abstract protected function definitions(): array;

    /** Base query with joins and the mandatory scoping (e.g. posted only). Columns are added by select(). */
    abstract protected function base(): Builder;

    /** Apply the user-chosen filters to the base query. @param array<string, mixed> $filters */
    abstract protected function applyFilters(Builder $query, array $filters): void;

    /** Default ORDER BY (raw, trusted). */
    abstract protected function defaultOrder(): string;

    /** Whole report restricted to Admin (monetary analysis). */
    public function adminOnly(): bool
    {
        return false;
    }

    public function availableTo(User $user): bool
    {
        return ! $this->adminOnly() || $user->canSeeMoney();
    }

    /** @return array<string, array{label: string, type: string, sortable: bool, searchable: bool}> */
    public function columns(User $user): array
    {
        $this->authorize($user);

        $columns = [];
        foreach ($this->definitions() as $key => $def) {
            if (($def['admin'] ?? false) && ! $user->canSeeMoney()) {
                continue;
            }

            $columns[$key] = [
                'label' => $def['label'],
                'type' => $def['type'] ?? 'text',
                'sortable' => $def['sortable'] ?? true,
                'searchable' => $def['searchable'] ?? false,
            ];
        }

        return $columns;
    }

    public function query(User $user, array $filters, ?string $search = null, ?string $sortColumn = null, string $sortDirection = 'asc'): Builder
    {
        $this->authorize($user);

        $defs = $this->definitions();
        $query = $this->base();

        foreach (array_keys($this->columns($user)) as $key) {
            $query->selectRaw("{$defs[$key]['expr']} AS `{$key}`");
        }

        $this->applyFilters($query, $filters);

        if ($search !== null && trim($search) !== '') {
            $term = '%'.strtr(trim($search), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $searchable = collect($this->columns($user))->filter(fn ($c) => $c['searchable'])->keys();
            $query->where(function (Builder $q) use ($searchable, $defs, $term) {
                foreach ($searchable as $key) {
                    $q->orWhereRaw("{$defs[$key]['expr']} LIKE ? ESCAPE '!'", [$term]);
                }
            });
        }

        $columns = $this->columns($user);
        if ($sortColumn !== null && isset($columns[$sortColumn]) && $columns[$sortColumn]['sortable']) {
            $query->orderByRaw("`{$sortColumn}` ".(strtolower($sortDirection) === 'desc' ? 'DESC' : 'ASC'));
        } else {
            $query->orderByRaw($this->defaultOrder());
        }

        return $query;
    }

    /**
     * Columns whose text opens a pop-up: column key => [kind (item|supplier), id expression]. The id rides along as `_link_<key>`.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public function links(): array
    {
        return [];
    }

    /** @return LengthAwarePaginator<int, array<string, mixed>> */
    public function paginate(User $user, array $filters, ?string $search, ?string $sortColumn, string $sortDirection, int $page, int $perPage): LengthAwarePaginator
    {
        $query = $this->query($user, $filters, $search, $sortColumn, $sortDirection);
        foreach ($this->links() as $key => [, $expr]) {
            $query->selectRaw("{$expr} AS `_link_{$key}`");
        }
        $paginator = $query->paginate($perPage, ['*'], 'page', $page);
        $paginator->setCollection($paginator->getCollection()->map(fn ($row) => (array) $row));

        return $paginator;
    }

    /** Every matching row, streamed (used by exports). @return LazyCollection<int, array<string, mixed>> */
    public function cursor(User $user, array $filters, ?string $search = null): LazyCollection
    {
        return $this->query($user, $filters, $search)->cursor()->map(fn ($row) => (array) $row);
    }

    protected function authorize(User $user): void
    {
        if (! $this->availableTo($user)) {
            throw new AuthorizationException('This report is Admin-only.');
        }
    }

    /** Shared period filter on a date expression. */
    protected function period(Builder $query, string $dateExpr, array $filters): void
    {
        if (! empty($filters['from'])) {
            $query->whereRaw("{$dateExpr} >= ?", [$filters['from']]);
        }
        if (! empty($filters['to'])) {
            $query->whereRaw("{$dateExpr} <= ?", [$filters['to']]);
        }
    }

    protected function machineFilter(Builder $query, string $machineCol, array $filters): void
    {
        $machine = $filters['machine_id'] ?? null;

        if ($machine === 'none') {
            $query->whereNull($machineCol);
        } elseif ($machine) {
            $query->where($machineCol, $machine);
        }
    }
}
