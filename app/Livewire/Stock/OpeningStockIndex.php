<?php

namespace App\Livewire\Stock;

use App\Enums\VoucherStatus;
use App\Livewire\Concerns\ExportsRegister;
use App\Livewire\Concerns\HasDataTable;
use App\Models\OpeningStock;
use App\Reports\Registers\OpeningStockRegisterReport;
use App\Reports\Report;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Stock Management > Opening Stock: the first quantity and value of each item, entered once. */
#[Layout('layouts.app', ['crumbs' => [['Stock Management'], ['Opening Stock']]])]
#[Title('Opening Stock')]
class OpeningStockIndex extends Component
{
    use ExportsRegister;
    use HasDataTable;

    protected function exportModel(): string
    {
        return OpeningStock::class;
    }

    protected function exportReport(): Report
    {
        return new OpeningStockRegisterReport;
    }

    protected function exportFilters(): array
    {
        return ['status' => $this->filter('status'), 'from' => $this->filter('from'), 'to' => $this->filter('to')];
    }

    protected function exportDescription(): array
    {
        return array_values(array_filter([
            $this->filter('status') ? 'Status: '.ucfirst((string) $this->filter('status')) : null,
            $this->filter('from') ? 'From '.$this->filter('from') : null,
            $this->filter('to') ? 'To '.$this->filter('to') : null,
        ]));
    }

    public function mount(): void
    {
        Gate::authorize('viewAny', OpeningStock::class);
    }

    protected function tableQuery(): Builder
    {
        $query = OpeningStock::query()
            ->with('creator:id,name')
            ->withCount('lines')
            ->when($this->filter('status'), fn (Builder $q, $v) => $q->where('status', $v))
            ->when($this->filter('from'), fn (Builder $q, $v) => $q->whereDate('transaction_date', '>=', $v))
            ->when($this->filter('to'), fn (Builder $q, $v) => $q->whereDate('transaction_date', '<=', $v));

        // Monetary totals are loaded for Admin only.
        return Auth::user()?->canSeeMoney() ? $query->withSum('lines', 'total_value') : $query;
    }

    protected function searchable(): array
    {
        return ['code', 'notes'];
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
        $chips = collect([
            $this->filter('status') ? ['label' => 'Status: '.ucfirst((string) $this->filter('status')), 'clear' => 'status'] : null,
            $this->filter('from') ? ['label' => 'From '.$this->filter('from'), 'clear' => 'from'] : null,
            $this->filter('to') ? ['label' => 'To '.$this->filter('to'), 'clear' => 'to'] : null,
        ])->filter()->values()->all();

        return view('livewire.stock.opening-stock-index', [
            'rows' => $this->rows(),
            'chips' => $chips,
            'statuses' => VoucherStatus::cases(),
            'admin' => Auth::user()?->canSeeMoney() ?? false,
        ]);
    }
}
