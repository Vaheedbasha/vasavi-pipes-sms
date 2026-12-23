<?php

namespace App\Livewire\Stock;

use App\Enums\VoucherStatus;
use App\Livewire\Concerns\ExportsRegister;
use App\Livewire\Concerns\HasDataTable;
use App\Models\InwardTransaction;
use App\Models\Item;
use App\Models\Supplier;
use App\Reports\Registers\InwardRegisterReport;
use App\Reports\Report;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Stock Management > Inward: material received from a supplier against an invoice. */
#[Layout('layouts.app', ['crumbs' => [['Stock Management'], ['Inward']]])]
#[Title('Inward')]
class InwardIndex extends Component
{
    use ExportsRegister;
    use HasDataTable;

    protected function selectFilters(): array
    {
        return ['supplier', 'item'];
    }

    protected function exportModel(): string
    {
        return InwardTransaction::class;
    }

    protected function exportReport(): Report
    {
        return new InwardRegisterReport;
    }

    protected function exportFilters(): array
    {
        return ['status' => $this->filter('status'), 'supplier_id' => $this->filter('supplier'), 'item_id' => $this->filter('item'), 'from' => $this->filter('from'), 'to' => $this->filter('to')];
    }

    protected function exportDescription(): array
    {
        return array_values(array_filter([
            $this->filter('status') ? 'Status: '.ucfirst((string) $this->filter('status')) : null,
            $this->filter('supplier') ? 'Supplier: '.(Supplier::find($this->filter('supplier'))?->name ?? '?') : null,
            $this->filter('item') ? 'Item: '.(Item::find($this->filter('item'))?->name ?? '?') : null,
            $this->filter('from') ? 'From '.$this->filter('from') : null,
            $this->filter('to') ? 'To '.$this->filter('to') : null,
        ]));
    }

    public function mount(): void
    {
        Gate::authorize('viewAny', InwardTransaction::class);
    }

    protected function tableQuery(): Builder
    {
        $query = InwardTransaction::query()
            ->with(['supplier:id,code,name', 'creator:id,name'])
            ->with(['lines.item:id,code,name'])
            ->withCount('lines')
            ->when($this->filter('status'), fn (Builder $q, $v) => $q->where('status', $v))
            ->when($this->filter('supplier'), fn (Builder $q, $v) => $q->where('supplier_id', $v))
            ->when($this->filter('item'), fn (Builder $q, $v) => $q->whereHas('lines', fn (Builder $l) => $l->where('item_id', $v)))
            ->when($this->filter('from'), fn (Builder $q, $v) => $q->whereDate('transaction_date', '>=', $v))
            ->when($this->filter('to'), fn (Builder $q, $v) => $q->whereDate('transaction_date', '<=', $v));

        // Monetary totals are loaded for Admin only.
        return Auth::user()?->canSeeMoney() ? $query->withSum('lines', 'line_total') : $query;
    }

    protected function searchable(): array
    {
        return ['code', 'invoice_number', 'supplier.name', 'lines.item.name', 'lines.item.code', 'lines.item.category.name'];
    }

    protected function sortable(): array
    {
        return ['code' => 'code', 'date' => 'transaction_date', 'invoice_date' => 'invoice_date', 'status' => 'status', 'entered' => 'created_at'];
    }

    protected function defaultSort(): array
    {
        return ['id', 'desc'];
    }

    public function render(): View
    {
        $suppliers = Supplier::query()->orderBy('name')->get(['id', 'name']);
        $items = Item::query()->visibleTo(Auth::user())->orderBy('name')->get(['id', 'code', 'name']);

        $chips = collect([
            $this->filter('status') ? ['label' => 'Status: '.ucfirst((string) $this->filter('status')), 'clear' => 'status'] : null,
            $this->filter('supplier') ? ['label' => 'Supplier: '.($suppliers->firstWhere('id', (int) $this->filter('supplier'))?->name ?? '?'), 'clear' => 'supplier'] : null,
            $this->filter('item') ? ['label' => 'Item: '.($items->firstWhere('id', (int) $this->filter('item'))?->name ?? '?'), 'clear' => 'item'] : null,
            $this->filter('from') ? ['label' => 'From '.$this->filter('from'), 'clear' => 'from'] : null,
            $this->filter('to') ? ['label' => 'To '.$this->filter('to'), 'clear' => 'to'] : null,
        ])->filter()->values()->all();

        return view('livewire.stock.inward-index', [
            'rows' => $this->rows(),
            'chips' => $chips,
            'statuses' => VoucherStatus::cases(),
            'suppliers' => $suppliers,
            'items' => $items,
            'admin' => Auth::user()?->canSeeMoney() ?? false,
        ]);
    }
}
