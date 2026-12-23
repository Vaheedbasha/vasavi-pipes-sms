<?php

namespace App\Livewire\Masters;

use App\Enums\ApprovalStatus;
use App\Livewire\Concerns\EditsItem;
use App\Livewire\Concerns\HasDataTable;
use App\Livewire\Concerns\ManagesMasterRecords;
use App\Models\Category;
use App\Models\Item;
use App\Models\Uom;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use TallStackUi\Traits\Interactions;

/**
 * Master Management > Items. Operators propose, an Admin approves. Current stock and WAC are read from the ledger
 * balance; money columns are loaded for Admin only.
 */
#[Layout('layouts.app', ['crumbs' => [['Master Management'], ['Items']]])]
#[Title('Items')]
class Items extends Component
{
    use EditsItem;
    use HasDataTable;
    use Interactions;
    use ManagesMasterRecords;
    use WithFileUploads;

    public function mount(): void
    {
        Gate::authorize('viewAny', Item::class);
    }

    protected function modelClass(): string
    {
        return Item::class;
    }

    protected function noun(): string
    {
        return 'Item';
    }

    protected function baseQuery(): Builder
    {
        return Item::query()->visibleTo(Auth::user());
    }

    protected function tableQuery(): Builder
    {
        $admin = Auth::user()?->canSeeMoney() ?? false;

        return $this->baseQuery()
            ->with(['category:id,name', 'uom:id,name'])
            // Operators get the quantity only; cost and value are never loaded for them.
            ->with(['balance' => fn ($q) => $admin ? $q : $q->select('item_id', 'quantity')])
            ->when($this->filter('status'), fn (Builder $q, $v) => $q->where('status', $v))
            ->when($this->filter('category'), fn (Builder $q, $v) => $q->where('category_id', $v))
            // Approved items at or below their minimum; an item with no ledger balance yet counts as zero stock.
            ->when($this->filter('stock') === 'low', fn (Builder $q) => $q->where('status', ApprovalStatus::Approved->value)->where(fn (Builder $w) => $w
                ->whereDoesntHave('balance')
                ->orWhereHas('balance', fn (Builder $b) => $b->whereColumn('item_balances.quantity', '<=', 'items.min_stock'))));
    }

    protected function searchable(): array
    {
        return ['code', 'name', 'category.name'];
    }

    protected function sortable(): array
    {
        return ['code' => 'code', 'name' => 'name', 'min' => 'min_stock', 'status' => 'status'];
    }

    protected function defaultSort(): array
    {
        return ['code', 'asc'];
    }

    protected function fillForm(?Model $record): void
    {
        $this->fillItemForm($record);
    }

    public function save(): void
    {
        $item = $this->saveItemForm($this->editing());
        if ($item === null) {
            return;
        }

        $this->formOpen = false;
        $this->toast()->success('Item saved', Auth::user()->isAdmin() ? "{$item->name} is approved and ready to use." : "{$item->name} is saved as a draft. Submit it for approval when ready.")->send();
    }

    public function render(): View
    {
        $categories = Category::selectable()->orderBy('name')->get(['id', 'name']);
        $filterCategories = Category::query()->visibleTo(Auth::user())->orderBy('name')->get(['id', 'name']);

        $chips = collect([
            $this->filter('status') ? ['label' => 'Status: '.(ApprovalStatus::tryFrom((string) $this->filter('status'))?->label() ?? $this->filter('status')), 'clear' => 'status'] : null,
            $this->filter('category') ? ['label' => 'Category: '.($filterCategories->firstWhere('id', (int) $this->filter('category'))?->name ?? '?'), 'clear' => 'category'] : null,
            $this->filter('stock') === 'low' ? ['label' => 'At or below minimum', 'clear' => 'stock'] : null,
        ])->filter()->values()->all();

        return view('livewire.masters.items', [
            'rows' => $this->rows(),
            'chips' => $chips,
            'statuses' => ApprovalStatus::cases(),
            'categories' => $categories,
            'filterCategories' => $filterCategories,
            'uoms' => Uom::selectable()->orderBy('name')->get(['id', 'name']),
            'admin' => Auth::user()?->canSeeMoney() ?? false,
        ]);
    }
}
