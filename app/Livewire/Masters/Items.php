<?php

namespace App\Livewire\Masters;

use App\Enums\ApprovalStatus;
use App\Livewire\Concerns\HasDataTable;
use App\Livewire\Concerns\ManagesMasterRecords;
use App\Models\Category;
use App\Models\Item;
use App\Models\Uom;
use App\Services\ItemPhoto;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use LogicException;
use TallStackUi\Traits\Interactions;

/**
 * Master Management > Items. Operators propose, an Admin approves. Current stock and WAC are read from the ledger
 * balance; money columns are loaded for Admin only.
 */
#[Layout('layouts.app', ['crumbs' => [['Master Management'], ['Items']]])]
#[Title('Items')]
class Items extends Component
{
    use HasDataTable;
    use Interactions;
    use ManagesMasterRecords;
    use WithFileUploads;

    public string $name = '';

    public string $description = '';

    /** @var TemporaryUploadedFile|null */
    public $photo = null;

    public bool $removePhoto = false;

    #[Locked]
    public bool $returnToDetails = false;

    public ?string $photoUrl = null;

    public string $category_id = '';

    public string $uom_id = '';

    public string $min_stock = '0';

    /** True when the item being edited already has ledger movements, so its UOM is locked (C7). */
    public bool $uomLocked = false;

    public function mount(): void
    {
        Gate::authorize('viewAny', Item::class);

        // Item Details links here to add an item or to edit one, with the form already open.
        if (request()->query('new')) {
            $this->openCreate();
        } elseif (ctype_digit((string) request()->query('edit'))) {
            $this->openEdit((int) request()->query('edit'));
            $this->returnToDetails = true;
        }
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
        $admin = Auth::user()?->isAdmin() ?? false;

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
        $this->name = $record?->name ?? '';
        $this->description = (string) $record?->description;
        $this->reset('photo', 'removePhoto');
        $this->photoUrl = $record ? ItemPhoto::url($record) : null;
        $this->category_id = (string) ($record?->category_id ?? '');
        $this->uom_id = (string) ($record?->uom_id ?? '');
        $this->min_stock = (string) ($record ? (float) $record->min_stock : '0');
        $this->uomLocked = (bool) $record?->hasStockMovements();
    }

    public function save(): void
    {
        $record = $this->editing();
        $locked = $record?->hasStockMovements() ?? false;

        $data = $this->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('items', 'name')->where('category_id', $this->category_id)->ignore($record?->getKey())],
            'category_id' => ['required', 'integer', $this->unchangedOrSelectable(Category::class, 'category_id', $record)],
            'uom_id' => $locked ? ['nullable'] : ['required', 'integer', $this->unchangedOrSelectable(Uom::class, 'uom_id', $record)],
            'min_stock' => ['required', 'numeric', 'min:0', 'max:999999999999'],
            'description' => ['nullable', 'string', 'max:1000'],
            'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png', 'max:10240'],
        ], [
            'name.unique' => 'An item with this name already exists in the selected category.',
        ], ['name' => 'item name', 'category_id' => 'category', 'uom_id' => 'UOM', 'min_stock' => 'minimum stock']);

        $payload = [
            'name' => $data['name'],
            'category_id' => (int) $data['category_id'],
            'min_stock' => $data['min_stock'],
            'description' => trim((string) $data['description']) ?: null,
        ];
        if (! $locked) {
            $payload['uom_id'] = (int) $data['uom_id'];
        }

        $oldPhoto = $record?->photo_path;
        $newPhoto = null;
        if ($this->photo) {
            $newPhoto = ItemPhoto::store((string) $this->photo->get());
            if ($newPhoto === null) {
                $this->addError('photo', 'This photo could not be read. Choose a different JPG or PNG.');

                return;
            }
            $payload['photo_path'] = $newPhoto;
        } elseif ($this->removePhoto) {
            $payload['photo_path'] = null;
        }

        try {
            $record ? $record->update($payload) : $record = Item::create($payload);
        } catch (LogicException $e) {
            ItemPhoto::delete($newPhoto);
            $this->addError('uom_id', $e->getMessage());

            return;
        }

        if (array_key_exists('photo_path', $payload)) {
            ItemPhoto::delete($oldPhoto);
        }
        $this->reset('photo', 'removePhoto');

        $this->formOpen = false;
        $toast = $this->toast()->success('Item saved', Auth::user()->isAdmin() ? "{$record->name} is approved and ready to use." : "{$record->name} is saved as a draft. Submit it for approval when ready.");
        if ($this->returnToDetails) {
            $toast->flash()->send();
            $this->redirectRoute('sms.stock.item-details', ['item' => $record->id], navigate: true);

            return;
        }
        $toast->send();
    }

    /** Accept only approved/active records, unless the value is the one already saved on the record. */
    private function unchangedOrSelectable(string $modelClass, string $column, ?Model $record): Closure
    {
        return function (string $attribute, $value, Closure $fail) use ($modelClass, $column, $record) {
            if ($record && (int) $record->getOriginal($column) === (int) $value) {
                return;
            }

            if (! $modelClass::selectable()->whereKey($value)->exists()) {
                $fail('The selected value is not available.');
            }
        };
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
            'admin' => Auth::user()?->isAdmin() ?? false,
        ]);
    }
}
