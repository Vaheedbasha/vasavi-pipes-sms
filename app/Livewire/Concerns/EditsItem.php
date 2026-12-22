<?php

namespace App\Livewire\Concerns;

use App\Enums\ValueTag;
use App\Models\Category;
use App\Models\Item;
use App\Models\Uom;
use App\Services\ItemPhoto;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use LogicException;

/**
 * The Item add/edit form fields and the one place that validates and saves them, shared by the Items master screen and
 * the Item Details pop-up so both follow the same rules. The using component also needs WithFileUploads.
 */
trait EditsItem
{
    public string $name = '';

    public string $description = '';

    /** @var TemporaryUploadedFile|null */
    public $photo = null;

    public bool $removePhoto = false;

    public ?string $photoUrl = null;

    public string $category_id = '';

    public string $uom_id = '';

    public string $min_stock = '0';

    public string $value_tag = '';

    /** True when the item being edited already has ledger movements, so its UOM is locked (C7). */
    public bool $uomLocked = false;

    protected function fillItemForm(?Item $record): void
    {
        $this->name = $record?->name ?? '';
        $this->description = (string) $record?->description;
        $this->reset('photo', 'removePhoto');
        $this->photoUrl = $record ? ItemPhoto::url($record) : null;
        $this->category_id = (string) ($record?->category_id ?? '');
        $this->uom_id = (string) ($record?->uom_id ?? '');
        $this->min_stock = (string) ($record ? (float) $record->min_stock : '0');
        $this->value_tag = $record?->value_tag?->value ?? '';
        $this->uomLocked = (bool) $record?->hasStockMovements();
    }

    /** Validates and saves the form. Returns the saved item, or null after adding an error to the form. */
    protected function saveItemForm(?Item $record): ?Item
    {
        $locked = $record?->hasStockMovements() ?? false;

        $data = $this->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('items', 'name')->where('category_id', $this->category_id)->ignore($record?->getKey())],
            'category_id' => ['required', 'integer', $this->unchangedOrSelectable(Category::class, 'category_id', $record)],
            'uom_id' => $locked ? ['nullable'] : ['required', 'integer', $this->unchangedOrSelectable(Uom::class, 'uom_id', $record)],
            'min_stock' => ['required', 'numeric', 'min:0', 'max:999999999999'],
            'value_tag' => ['required', Rule::enum(ValueTag::class)],
            'description' => ['nullable', 'string', 'max:1000'],
            'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png', 'max:10240'],
        ], [
            'name.unique' => 'An item with this name already exists in the selected category.',
        ], ['name' => 'item name', 'category_id' => 'category', 'uom_id' => 'UOM', 'min_stock' => 'minimum stock', 'value_tag' => 'value tag']);

        $payload = [
            'name' => $data['name'],
            'category_id' => (int) $data['category_id'],
            'min_stock' => $data['min_stock'],
            'value_tag' => $data['value_tag'],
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

                return null;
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

            return null;
        }

        if (array_key_exists('photo_path', $payload)) {
            ItemPhoto::delete($oldPhoto);
        }
        $this->reset('photo', 'removePhoto');

        return $record;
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
}
