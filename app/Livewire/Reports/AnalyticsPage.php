<?php

namespace App\Livewire\Reports;

use App\Models\Category;
use App\Models\Department;
use App\Models\Item;
use App\Models\Machine;
use App\Models\Supplier;
use App\Models\Uom;
use App\Reports\Analytics\AnalyticsReport;
use App\Services\Analytics\AnalyticsContext;
use App\Services\Analytics\AnalyticsFilters;
use App\Services\AnalyticsExporter;
use App\Support\FinancialYear;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Base of the four analytics pages (Stock, Inward, Consumption, Financial Year). A page only names its report; the
 * filters, charts, supporting table and exports are shared. Every figure is built by the report for the signed-in user,
 * so a Stores Operator never receives a monetary value (the services do not select one for them).
 */
abstract class AnalyticsPage extends Component
{
    use WithPagination;

    /** @var array<string, mixed> */
    #[Url(history: true)]
    public array $filters = [];

    #[Url(as: 'q', history: true)]
    public string $search = '';

    #[Url(as: 'sort', history: true)]
    public string $sortBy = '';

    #[Url(as: 'dir', history: true)]
    public string $sortDir = 'desc';

    public int $perPage = 10;

    abstract protected function reportKey(): string;

    protected function report(): AnalyticsReport
    {
        return AnalyticsReport::find($this->reportKey()) ?? abort(404);
    }

    public function mount(): void
    {
        abort_unless(Auth::check(), 403);

        $keys = $this->report()->filterKeys();

        // A fresh visit starts on the current financial year (or the default comparison), unless the URL says otherwise.
        if (in_array('fy', $keys, true) && ! array_key_exists('fy', $this->filters)) {
            $this->filters['fy'] = (string) FinancialYear::current();
        }
        if (in_array('compare', $keys, true) && Auth::user()->isAdmin() && empty($this->filters['compare']) && $this->report()->defaultCompare() !== []) {
            $this->filters['compare'] = array_map('strval', $this->report()->defaultCompare());
        }
        $this->blankSelectFilters();
    }

    /** The searchable dropdowns bind to their key, so it must exist even while nothing is chosen. */
    private function blankSelectFilters(): void
    {
        foreach (array_intersect(['department', 'machine', 'supplier', 'category', 'item'], $this->report()->filterKeys()) as $key) {
            $this->filters[$key] ??= '';
        }
    }

    /** The chosen filters only, without the empty dropdown placeholders. @return array<string, mixed> */
    private function activeFilters(): array
    {
        return array_filter($this->filters, fn ($v) => $v !== null && $v !== '' && $v !== []);
    }

    public function updatedFilters(): void
    {
        // Drop empty values and keep only filters this page actually has.
        $keys = $this->report()->filterKeys();
        $this->filters = array_filter(
            array_intersect_key($this->filters, array_flip($keys)),
            fn ($v) => $v !== null && $v !== '' && $v !== [],
        );
        $this->blankSelectFilters();
        $this->keepNewestComparedYears();
        $this->resetPage();
    }

    /** Four financial years is the most a comparison shows; ticking a fifth drops the oldest. */
    private function keepNewestComparedYears(): void
    {
        $years = array_map('strval', (array) ($this->filters['compare'] ?? []));
        if (count($years) > 4) {
            sort($years);
            $this->filters['compare'] = array_slice($years, -4);
        }
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedPerPage(): void
    {
        if (! in_array($this->perPage, [10, 25, 50], true)) {
            $this->perPage = 10;
        }
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->reset('filters', 'search', 'sortBy');
        $this->mount();
        $this->resetPage();
    }

    public function sort(string $key): void
    {
        $this->sortDir = ($this->sortBy === $key && $this->sortDir === 'asc') ? 'desc' : ($this->sortBy === $key ? 'asc' : 'desc');
        $this->sortBy = $key;
        $this->resetPage();
    }

    /** Excel with native charts. scope = filtered (what is on screen) or all (every period, nothing filtered). */
    public function exportExcel(string $scope = 'filtered'): StreamedResponse
    {
        return $this->download('xlsx', $scope);
    }

    /** @param  array<string, string>  $images  chart title => PNG captured in the browser */
    public function exportPdf(array $images = [], string $scope = 'filtered'): StreamedResponse
    {
        return $this->download('pdf', $scope, $images);
    }

    /** @param  array<string, string>  $images */
    private function download(string $format, string $scope, array $images = []): StreamedResponse
    {
        Gate::authorize('reports.export');
        $scope = $scope === 'all' ? 'all' : 'filtered';
        $filters = $scope === 'filtered' ? $this->activeFilters() : ['fy' => 'all', 'compare' => $this->report()->defaultCompare()];

        $file = AnalyticsExporter::exportReport($this->report(), Auth::user(), $format, $filters, $scope, $images);

        return response()->streamDownload(fn () => print ($file['content']), $file['filename'], ['Content-Type' => $file['mime']]);
    }

    public function render(): View
    {
        $user = Auth::user();
        $report = $this->report();
        $filters = $this->activeFilters();
        $parsed = AnalyticsFilters::fromArray($filters);
        $keys = $report->filterKeys();

        $data = $report->build($user, $filters);

        $columns = $report->tableColumns($user, $parsed);
        $allowed = array_column(array_filter($columns, fn ($c) => $c['sortable']), 'key');
        $sort = in_array($this->sortBy, $allowed, true) ? $this->sortBy : null;
        $table = $report->tablePage($user, $parsed, $this->search, $sort, $this->sortDir === 'asc' ? 'asc' : 'desc', $this->getPage(), $this->perPage);

        $show = fn (string $k) => in_array($k, $keys, true);

        return view('livewire.reports.page', [
            'report' => $report,
            'kpis' => $data['kpis'],
            'charts' => $data['charts'],
            'context' => AnalyticsContext::line($filters),
            'columns' => $columns,
            'links' => $report->tableLinks(),
            'sortKey' => $sort,
            'table' => $table,
            'tableTitle' => $report->tableHeading($user, $parsed),
            'admin' => $user->canSeeMoney(),
            'keys' => $keys,
            'financialYears' => FinancialYear::options(),
            'departments' => $show('department') ? Department::query()->orderBy('name')->get(['id', 'name']) : collect(),
            'machines' => $show('machine') ? Machine::query()->orderBy('name')->get(['id', 'name']) : collect(),
            'categories' => $show('category') ? Category::query()->orderBy('name')->get(['id', 'name']) : collect(),
            'items' => $show('item') ? Item::query()->orderBy('name')->get(['id', 'code', 'name']) : collect(),
            'suppliers' => $show('supplier') ? Supplier::query()->orderBy('name')->get(['id', 'name']) : collect(),
            'uoms' => $show('uom') ? Uom::query()->orderBy('name')->get(['id', 'name']) : collect(),
        ]);
    }
}
