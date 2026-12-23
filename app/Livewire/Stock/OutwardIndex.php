<?php

namespace App\Livewire\Stock;

use App\Enums\VoucherStatus;
use App\Livewire\Concerns\ExportsRegister;
use App\Livewire\Concerns\HasDataTable;
use App\Models\Department;
use App\Models\Item;
use App\Models\OutwardVoucher;
use App\Reports\Registers\OutwardRegisterReport;
use App\Reports\Report;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Stock Management > Outward: material issued to a department. */
#[Layout('layouts.app', ['crumbs' => [['Stock Management'], ['Outward']]])]
#[Title('Outward')]
class OutwardIndex extends Component
{
    use ExportsRegister;
    use HasDataTable;

    protected function selectFilters(): array
    {
        return ['department', 'item'];
    }

    protected function exportModel(): string
    {
        return OutwardVoucher::class;
    }

    protected function exportReport(): Report
    {
        return new OutwardRegisterReport;
    }

    protected function exportFilters(): array
    {
        return ['status' => $this->filter('status'), 'department_id' => $this->filter('department'), 'item_id' => $this->filter('item'), 'from' => $this->filter('from'), 'to' => $this->filter('to')];
    }

    protected function exportDescription(): array
    {
        return array_values(array_filter([
            $this->filter('status') ? 'Status: '.ucfirst((string) $this->filter('status')) : null,
            $this->filter('department') ? 'Department: '.(Department::find($this->filter('department'))?->name ?? '?') : null,
            $this->filter('item') ? 'Item: '.(Item::find($this->filter('item'))?->name ?? '?') : null,
            $this->filter('from') ? 'From '.$this->filter('from') : null,
            $this->filter('to') ? 'To '.$this->filter('to') : null,
        ]));
    }

    public function mount(): void
    {
        Gate::authorize('viewAny', OutwardVoucher::class);
    }

    protected function tableQuery(): Builder
    {
        $query = OutwardVoucher::query()
            ->with(['department:id,name', 'creator:id,name'])
            ->with(['lines.item:id,code,name'])
            ->withCount('lines')
            ->when($this->filter('status'), fn (Builder $q, $v) => $q->where('status', $v))
            ->when($this->filter('department'), fn (Builder $q, $v) => $q->where('department_id', $v))
            ->when($this->filter('item'), fn (Builder $q, $v) => $q->whereHas('lines', fn (Builder $l) => $l->where('item_id', $v)))
            ->when($this->filter('from'), fn (Builder $q, $v) => $q->whereDate('transaction_date', '>=', $v))
            ->when($this->filter('to'), fn (Builder $q, $v) => $q->whereDate('transaction_date', '<=', $v));

        // Monetary totals are loaded for Admin only.
        return Auth::user()?->canSeeMoney() ? $query->withSum('lines', 'issue_value') : $query;
    }

    protected function searchable(): array
    {
        return ['code', 'requested_by', 'department.name', 'lines.item.name', 'lines.item.code', 'lines.item.category.name'];
    }

    protected function sortable(): array
    {
        return ['code' => 'code', 'date' => 'transaction_date', 'status' => 'status', 'entered' => 'created_at'];
    }

    protected function defaultSort(): array
    {
        return ['id', 'desc'];
    }

    public function render(): View
    {
        $departments = Department::query()->orderBy('name')->get(['id', 'name']);
        $items = Item::query()->visibleTo(Auth::user())->orderBy('name')->get(['id', 'code', 'name']);

        $chips = collect([
            $this->filter('status') ? ['label' => 'Status: '.ucfirst((string) $this->filter('status')), 'clear' => 'status'] : null,
            $this->filter('department') ? ['label' => 'Department: '.($departments->firstWhere('id', (int) $this->filter('department'))?->name ?? '?'), 'clear' => 'department'] : null,
            $this->filter('item') ? ['label' => 'Item: '.($items->firstWhere('id', (int) $this->filter('item'))?->name ?? '?'), 'clear' => 'item'] : null,
            $this->filter('from') ? ['label' => 'From '.$this->filter('from'), 'clear' => 'from'] : null,
            $this->filter('to') ? ['label' => 'To '.$this->filter('to'), 'clear' => 'to'] : null,
        ])->filter()->values()->all();

        return view('livewire.stock.outward-index', [
            'rows' => $this->rows(),
            'chips' => $chips,
            'statuses' => VoucherStatus::cases(),
            'departments' => $departments,
            'items' => $items,
            'admin' => Auth::user()?->canSeeMoney() ?? false,
        ]);
    }
}
