<?php

namespace App\Livewire\Admin;

use App\Exceptions\StockException;
use App\Livewire\Concerns\HasDataTable;
use App\Models\RecycleBinItem;
use App\Services\RecycleBin;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use TallStackUi\Traits\Interactions;

/** Administration > Recycle Bin (Admin only): deleted draft vouchers can be restored as drafts or discarded for good. */
#[Layout('layouts.app', ['crumbs' => [['Administration & Control'], ['Recycle Bin']]])]
#[Title('Recycle Bin')]
class RecycleBinPage extends Component
{
    use HasDataTable;
    use Interactions;

    /** The pop-up a row opens: what was deleted, with Restore and Delete permanently. */
    public bool $viewOpen = false;

    #[Locked]
    public ?int $viewId = null;

    public function mount(): void
    {
        Gate::authorize('viewAny', RecycleBinItem::class);
    }

    public function openView(int $id): void
    {
        Gate::authorize('viewAny', RecycleBinItem::class);
        $this->viewId = RecycleBinItem::findOrFail($id)->id;
        $this->viewOpen = true;
    }

    #[Computed]
    public function viewing(): ?RecycleBinItem
    {
        return $this->viewId === null ? null : RecycleBinItem::query()->with('deleter:id,name')->find($this->viewId);
    }

    protected function tableQuery(): Builder
    {
        return RecycleBinItem::query()->with('deleter:id,name');
    }

    protected function searchable(): array
    {
        return ['label'];
    }

    protected function sortable(): array
    {
        return ['voucher' => 'label', 'deleted' => 'deleted_at'];
    }

    protected function defaultSort(): array
    {
        return ['deleted_at', 'desc'];
    }

    public function askRestore(int $id): void
    {
        $item = RecycleBinItem::findOrFail($id);
        Gate::authorize('restore', $item);

        $this->dialog()
            ->question("Restore {$item->label}?", 'It returns as a draft that you can edit and post again.')
            ->confirm('Restore', 'restore', $id)
            ->cancel('Cancel')
            ->send();
    }

    public function restore(int $id): void
    {
        $item = RecycleBinItem::findOrFail($id);
        Gate::authorize('restore', $item);

        try {
            RecycleBin::restore($item, Auth::user());
            $this->viewOpen = false;
            $this->toast()->success('Restored', "{$item->label} is back as a draft.")->send();
        } catch (StockException $e) {
            $this->toast()->error('Cannot restore', $e->getMessage())->send();
        }
    }

    public function askDestroy(int $id): void
    {
        $item = RecycleBinItem::findOrFail($id);
        Gate::authorize('delete', $item);

        $this->dialog()
            ->error("Delete {$item->label} permanently?", 'This removes the saved copy for good and cannot be undone.')
            ->confirm('Delete permanently', 'destroy', $id)
            ->cancel('Keep it')
            ->send();
    }

    public function destroy(int $id): void
    {
        $item = RecycleBinItem::findOrFail($id);
        Gate::authorize('delete', $item);

        RecycleBin::destroy($item, Auth::user());
        $this->viewOpen = false;
        $this->toast()->success('Deleted permanently', "{$item->label} was removed.")->send();
    }

    public function render(): View
    {
        return view('livewire.admin.recycle-bin-page', ['rows' => $this->rows()]);
    }
}
