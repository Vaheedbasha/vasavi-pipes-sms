<?php

namespace App\Livewire\CostCentre;

use App\Models\Category;
use App\Models\Department;
use App\Models\Item;
use App\Models\Machine;
use App\Services\ConsumptionReport;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Cost Centre Management > Consumption (Admin only). Consumption is the posted Outward value (valued at the
 * Outward WAC); Opening Stock and Inward are never consumption. All figures come from ConsumptionReport.
 */
#[Layout('layouts.app', ['crumbs' => [['Cost Centre Management'], ['Consumption']]])]
#[Title('Cost Centre Consumption')]
class Consumption extends Component
{
    use WithPagination;

    private const GROUPS = [
        'department_machine' => 'Department → Machine',
        'department' => 'Department',
        'machine' => 'Machine',
        'item' => 'Item',
        'category' => 'Category',
        'month' => 'Month',
    ];

    private const PER_PAGE = 20;

    #[Url(as: 'by', history: true)]
    public string $group = 'department_machine';

    #[Url(history: true)]
    public ?string $from = null;

    #[Url(history: true)]
    public ?string $to = null;

    #[Url(history: true)]
    public ?string $department = null;

    #[Url(history: true)]
    public ?string $machine = null;

    #[Url(history: true)]
    public ?string $category = null;

    #[Url(history: true)]
    public ?string $item = null;

    public function mount(): void
    {
        Gate::authorize('admin-only');

        // The financial year to date unless the URL already carries a range.
        $this->from ??= ConsumptionReport::financialYearStart()->toDateString();
        $this->to ??= now()->toDateString();
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->reset('department', 'machine', 'category', 'item');
        $this->from = ConsumptionReport::financialYearStart()->toDateString();
        $this->to = now()->toDateString();
        $this->resetPage();
    }

    /** The label of one result row, for the table and the charts. */
    private function labelOf(array $row): string
    {
        return match ($this->group) {
            'department_machine' => ($row['department'] ?? '—').' → '.($row['machine'] ?? ConsumptionReport::NOT_SPECIFIED),
            'department' => (string) $row['department'],
            'machine' => (string) ($row['machine'] ?? ConsumptionReport::NOT_SPECIFIED),
            'item' => (string) $row['item'],
            'category' => (string) $row['category'],
            'month' => Carbon::createFromFormat('Y-m', $row['month'])->format('M Y'),
            default => '—',
        };
    }

    /** @return Collection<int, array<string, mixed>> */
    private function rows(): Collection
    {
        // Authorised again here: a Livewire update request must never rely on the mount-time check alone.
        Gate::authorize('admin-only');

        $group = array_key_exists($this->group, self::GROUPS) ? $this->group : 'department_machine';

        return ConsumptionReport::run(Auth::user(), [
            'from' => $this->from ?: null,
            'to' => $this->to ?: null,
            'department_id' => $this->department ?: null,
            'machine_id' => $this->machine ?: null,
            'category_id' => $this->category ?: null,
            'item_id' => $this->item ?: null,
        ], $group)->map(fn (array $r) => $r + ['label' => $this->labelOf($r)]);
    }

    public function render(): View
    {
        if (! array_key_exists($this->group, self::GROUPS)) {
            $this->group = 'department_machine';
        }

        $rows = $this->rows();
        $totals = ConsumptionReport::totals($rows);
        $page = $this->getPage();
        $paginated = new LengthAwarePaginator(
            $rows->forPage($page, self::PER_PAGE)->values(),
            $rows->count(),
            self::PER_PAGE,
            $page,
            ['path' => request()->url(), 'pageName' => 'page'],
        );

        // Charts: the ten largest groups by value (time order for months), and a share chart of the top six plus the rest.
        $ranked = $this->group === 'month' ? $rows : $rows->sortByDesc(fn ($r) => (float) $r['outward_value'])->values();
        $bars = $ranked->take($this->group === 'month' ? 36 : 10);
        $top = $rows->sortByDesc(fn ($r) => (float) $r['outward_value'])->values();
        $shareLabels = $top->take(6)->pluck('label')->all();
        $shareData = $top->take(6)->map(fn ($r) => (float) $r['outward_value'])->all();
        if ($top->count() > 6) {
            $shareLabels[] = 'All others';
            $shareData[] = (float) $top->slice(6)->sum(fn ($r) => (float) $r['outward_value']);
        }

        $named = fn (string $model, string $col = 'name') => $model::query()->orderBy($col)->get(['id', $col]);

        return view('livewire.cost-centre.consumption', [
            'groups' => self::GROUPS,
            'rows' => $paginated,
            'groupCount' => $rows->count(),
            'totals' => $totals,
            'barLabels' => $bars->pluck('label')->all(),
            'barData' => $bars->map(fn ($r) => (float) $r['outward_value'])->all(),
            'largest' => $top->first(),
            'shareLabels' => $shareLabels,
            'shareData' => $shareData,
            'departments' => $named(Department::class),
            'machines' => $named(Machine::class),
            'categories' => $named(Category::class),
            'items' => Item::query()->orderBy('name')->get(['id', 'code', 'name']),
            'notSpecified' => ConsumptionReport::NOT_SPECIFIED,
        ]);
    }
}
