<?php

namespace App\Livewire\Concerns;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

/**
 * The shared list behaviour for every table screen: search, sortable columns, filters kept in the URL,
 * page size and pagination. A screen supplies the base query (already authorised and scoped), which columns
 * are searchable and which are sortable; it never builds its own paging or sorting.
 */
trait HasDataTable
{
    use WithPagination;

    #[Url(as: 'q', history: true)]
    public string $search = '';

    #[Url(as: 'sort', history: true)]
    public string $sortBy = '';

    #[Url(as: 'dir', history: true)]
    public string $sortDir = 'asc';

    /** @var array<string, mixed> */
    #[Url(history: true)]
    public array $filters = [];

    public int $perPage = 15;

    /** @var list<int> */
    protected array $perPageOptions = [10, 15, 25, 50, 100];

    abstract protected function tableQuery(): Builder;

    /** Filter keys shown as searchable dropdowns: they must always exist in $filters, even when empty. @return list<string> */
    protected function selectFilters(): array
    {
        return [];
    }

    public function mountHasDataTable(): void
    {
        $this->blankSelectFilters();
    }

    private function blankSelectFilters(): void
    {
        foreach ($this->selectFilters() as $key) {
            $this->filters[$key] ??= '';
        }
    }

    /** Columns searched with LIKE. Use "relation.column" to search through a relationship. @return list<string> */
    protected function searchable(): array
    {
        return [];
    }

    /** Sort key => database column. Only keys listed here can be sorted. @return array<string, string> */
    protected function sortable(): array
    {
        return [];
    }

    /** @return array{0: string, 1: 'asc'|'desc'} */
    protected function defaultSort(): array
    {
        return ['id', 'desc'];
    }

    public function sort(string $key): void
    {
        if (! array_key_exists($key, $this->sortable())) {
            return;
        }

        if ($this->sortBy === $key) {
            $this->sortDir = $this->sortDir === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortBy = $key;
            $this->sortDir = 'asc';
        }

        $this->resetPage();
    }

    public function clearFilter(string $key): void
    {
        unset($this->filters[$key]);
        $this->blankSelectFilters();
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->filters = [];
        $this->blankSelectFilters();
        $this->search = '';
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedFilters(): void
    {
        $this->filters = array_filter($this->filters, fn ($v) => $v !== null && $v !== '');
        $this->blankSelectFilters();
        $this->resetPage();
    }

    public function updatedPerPage(): void
    {
        if (! in_array($this->perPage, $this->perPageOptions, true)) {
            $this->perPage = 15;
        }

        $this->resetPage();
    }

    protected function filter(string $key): mixed
    {
        $value = $this->filters[$key] ?? null;

        return $value === '' ? null : $value;
    }

    protected function rows(): LengthAwarePaginator
    {
        $query = $this->tableQuery();
        $term = trim($this->search);

        if ($term !== '' && $this->searchable() !== []) {
            $like = '%'.addcslashes($term, '\\%_').'%';
            $query->where(function (Builder $q) use ($like) {
                foreach ($this->searchable() as $column) {
                    if (str_contains($column, '.')) {
                        // "a.b.column": every segment but the last is a (nested) relationship.
                        $parts = explode('.', $column);
                        $field = array_pop($parts);
                        $q->orWhereHas(implode('.', $parts), fn (Builder $r) => $r->where($field, 'like', $like));
                    } else {
                        $q->orWhere($column, 'like', $like);
                    }
                }
            });
        }

        $sortable = $this->sortable();
        if ($this->sortBy !== '' && isset($sortable[$this->sortBy])) {
            $query->orderBy($sortable[$this->sortBy], $this->sortDir === 'desc' ? 'desc' : 'asc');
        } else {
            [$column, $direction] = $this->defaultSort();
            $query->orderBy($column, $direction);
        }

        $perPage = in_array($this->perPage, $this->perPageOptions, true) ? $this->perPage : 15;

        return $query->paginate($perPage);
    }
}
