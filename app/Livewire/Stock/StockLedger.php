<?php

namespace App\Livewire\Stock;

use App\Enums\MovementType;
use App\Livewire\Concerns\ExportsRegister;
use App\Livewire\Concerns\HasDataTable;
use App\Models\Item;
use App\Models\StockMovement;
use App\Reports\Registers\StockLedgerReport;
use App\Reports\Report;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Stock Management > Stock Ledger: the read-only history of every stock change. Money columns are Admin only. */
#[Layout('layouts.app', ['crumbs' => [['Stock Management'], ['Stock Ledger']]])]
#[Title('Stock Ledger')]
class StockLedger extends Component
{
    use ExportsRegister;
    use HasDataTable;

    protected function exportModel(): string
    {
        return StockMovement::class;
    }

    protected function exportReport(): Report
    {
        return new StockLedgerReport;
    }

    protected function exportFilters(): array
    {
        return ['item_id' => $this->filter('item'), 'movement_type' => $this->filter('type'), 'from' => $this->filter('from'), 'to' => $this->filter('to')];
    }

    protected function exportDescription(): array
    {
        return array_values(array_filter([
            $this->filter('item') ? 'Item: '.(Item::find($this->filter('item'))?->name ?? '?') : null,
            $this->filter('type') ? 'Type: '.(MovementType::tryFrom((string) $this->filter('type'))?->label() ?? $this->filter('type')) : null,
            $this->filter('from') ? 'From '.$this->filter('from') : null,
            $this->filter('to') ? 'To '.$this->filter('to') : null,
        ]));
    }

    public function mount(): void
    {
        Gate::authorize('viewAny', StockMovement::class);
    }

    protected function tableQuery(): Builder
    {
        $query = StockMovement::query()
            ->with(['item:id,code,name', 'user:id,name', 'source'])
            ->when($this->filter('item'), fn (Builder $q, $v) => $q->where('item_id', $v))
            ->when($this->filter('type'), fn (Builder $q, $v) => $q->where('movement_type', $v))
            ->when($this->filter('from'), fn (Builder $q, $v) => $q->whereDate('transaction_date', '>=', $v))
            ->when($this->filter('to'), fn (Builder $q, $v) => $q->whereDate('transaction_date', '<=', $v));

        // Operators: an explicit column list, so cost and value data never leave the database.
        return Auth::user()?->canSeeMoney() ? $query : $query->select([
            'id', 'item_id', 'movement_type', 'source_type', 'source_id', 'transaction_date',
            'entered_at', 'quantity_in', 'quantity_out', 'balance_after', 'created_by', 'reason',
        ]);
    }

    protected function searchable(): array
    {
        return ['item.code', 'item.name'];
    }

    protected function sortable(): array
    {
        return ['date' => 'transaction_date', 'entered' => 'entered_at'];
    }

    protected function defaultSort(): array
    {
        return ['id', 'desc'];
    }

    public function render(): View
    {
        $items = Item::query()->orderBy('name')->get(['id', 'code', 'name']);

        $chips = collect([
            $this->filter('item') ? ['label' => 'Item: '.($items->firstWhere('id', (int) $this->filter('item'))?->name ?? '?'), 'clear' => 'item'] : null,
            $this->filter('type') ? ['label' => 'Type: '.(MovementType::tryFrom((string) $this->filter('type'))?->label() ?? $this->filter('type')), 'clear' => 'type'] : null,
            $this->filter('from') ? ['label' => 'From '.$this->filter('from'), 'clear' => 'from'] : null,
            $this->filter('to') ? ['label' => 'To '.$this->filter('to'), 'clear' => 'to'] : null,
        ])->filter()->values()->all();

        return view('livewire.stock.stock-ledger', [
            'rows' => $this->rows(),
            'chips' => $chips,
            'items' => $items,
            'types' => MovementType::cases(),
            'admin' => Auth::user()?->canSeeMoney() ?? false,
        ]);
    }
}
