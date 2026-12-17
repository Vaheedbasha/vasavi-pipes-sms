<?php

namespace App\Livewire\Masters;

use App\Livewire\Concerns\EditsItem;
use App\Models\Category;
use App\Models\Item;
use App\Models\Uom;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;
use TallStackUi\Traits\Interactions;

/** The Add / Edit item form on its own, for the pop-up on Item Details. The Items master screen uses the same fields and rules. */
class ItemForm extends Component
{
    use EditsItem;
    use Interactions;
    use WithFileUploads;

    #[Locked]
    public ?int $itemId = null;

    public function mount(?int $id = null): void
    {
        if ($id === null) {
            Gate::authorize('create', Item::class);
            $this->fillItemForm(null);

            return;
        }

        $record = Item::query()->visibleTo(Auth::user())->findOrFail($id);
        Gate::authorize('update', $record);
        $this->itemId = $record->id;
        $this->fillItemForm($record);
    }

    public function save(): void
    {
        $record = null;
        if ($this->itemId !== null) {
            $record = Item::query()->visibleTo(Auth::user())->findOrFail($this->itemId);
            Gate::authorize('update', $record);
        } else {
            Gate::authorize('create', Item::class);
        }

        $item = $this->saveItemForm($record);
        if ($item === null) {
            return;
        }

        $this->toast()->success('Item saved', Auth::user()->isAdmin() ? "{$item->name} is approved and ready to use." : "{$item->name} is saved as a draft. Submit it for approval when ready.")->send();
        $this->dispatch('item-saved', id: $item->id, created: $record === null);
    }

    public function render(): View
    {
        return view('livewire.masters.item-form', [
            'editingId' => $this->itemId,
            'categories' => Category::selectable()->orderBy('name')->get(['id', 'name']),
            'uoms' => Uom::selectable()->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
