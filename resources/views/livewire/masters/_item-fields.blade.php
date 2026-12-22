<div class="sm:col-span-2"><x-input wire:model="name" label="Item name *" autocomplete="off" /></div>
<x-select.native wire:model="category_id" label="Category *">
    <option value="">Choose a category</option>
    @foreach ($categories as $c)
        <option value="{{ $c->id }}">{{ $c->name }}</option>
    @endforeach
    @if ($editingId && $category_id && ! $categories->contains('id', (int) $category_id))
        <option value="{{ $category_id }}">(current category)</option>
    @endif
</x-select.native>
<div>
    <x-select.native wire:model="uom_id" label="Unit of measure *" :disabled="$uomLocked">
        <option value="">Choose a unit</option>
        @foreach ($uoms as $u)
            <option value="{{ $u->id }}">{{ $u->name }}</option>
        @endforeach
        @if ($editingId && $uom_id && ! $uoms->contains('id', (int) $uom_id))
            <option value="{{ $uom_id }}">(current unit)</option>
        @endif
    </x-select.native>
    <p class="mt-1 text-xs text-muted">One fixed unit per item; it cannot change once stock movements exist.</p>
</div>
<x-input wire:model="min_stock" type="number" step="0.001" min="0" label="Minimum stock (reorder level) *" />
<div>
    <x-select.native wire:model="value_tag" label="Value tag *">
        <option value="">Choose a tag</option>
        @foreach (\App\Enums\ValueTag::cases() as $t)
            <option value="{{ $t->value }}">{{ $t->label() }}</option>
        @endforeach
    </x-select.native>
    <p class="mt-1 text-xs text-muted">How valuable this item is: High (red), Medium (green) or Low (blue).</p>
</div>
<div class="sm:col-span-2"><x-textarea wire:model="description" label="Description" rows="3" maxlength="1000" /></div>
<div class="sm:col-span-2">
    <label for="item-photo" class="block text-sm font-medium text-ink">Photo</label>
    @if ($photoUrl && ! $removePhoto && ! $photo)
        <img src="{{ $photoUrl }}" alt="Current photo of the item" class="mt-1 h-24 w-24 rounded-md border border-line object-cover">
    @endif
    <input id="item-photo" type="file" wire:model="photo" accept="image/jpeg,image/png" wire:key="item-photo-{{ $editingId ?? 'new' }}"
           class="mt-1 block w-full text-sm text-muted file:mr-3 file:rounded-md file:border file:border-line file:bg-surface-2 file:px-3 file:py-1.5 file:text-sm file:text-ink">
    <p class="mt-1 text-xs text-muted">Optional. One JPG or PNG, up to 10 MB; it is made smaller when saved.</p>
    <p wire:loading wire:target="photo" class="mt-1 text-xs text-muted">Uploading…</p>
    @error('photo') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
    @if ($photoUrl && ! $photo)
        <label class="mt-2 flex items-center gap-2 text-sm text-ink"><input type="checkbox" wire:model.live="removePhoto" class="rounded border-line"> Remove this photo</label>
    @endif
</div>
