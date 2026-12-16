<div>
    <x-sms.page-header title="Items" description="Everything the stores hold. Stock and average cost come from the ledger and cannot be edited here. New items from the Stores team need an Admin's approval.">
        <x-slot:actions>
            @can('create', \App\Models\Item::class)
                <x-button text="Add item" icon="plus" wire:click="openCreate" />
            @endcan
        </x-slot:actions>
    </x-sms.page-header>

    <x-sms.data-table compact
        :columns="array_values(array_filter([
            ['key' => 'name', 'label' => 'Item', 'sortable' => true],
            ['key' => 'stock', 'label' => 'In stock', 'align' => 'right'],
            $admin ? ['key' => 'value', 'label' => 'Stock value', 'align' => 'right', 'class' => 'hidden md:table-cell'] : null,
            ['key' => 'status', 'label' => 'Status', 'sortable' => true, 'class' => 'hidden md:table-cell'],
            ['key' => 'actions', 'label' => 'Actions', 'align' => 'right', 'class' => 'hidden md:table-cell'],
        ]))"
        :rows="$rows" :sort-by="$sortBy" :sort-dir="$sortDir" :term="$search" :chips="$chips" :per-page="$perPage"
        placeholder="Search item, code or category" empty-icon="cube" empty-title="No items yet" empty-description="Add the first item with its category, unit and minimum stock.">

        <x-slot:filters>
            <x-sms.filter-select label="Filter by category" wire:model.live="filters.category">
                <option value="">All categories</option>
                @foreach ($filterCategories as $c)
                    <option value="{{ $c->id }}">{{ $c->name }}</option>
                @endforeach
            </x-sms.filter-select>
            <x-sms.filter-select label="Filter by stock level" wire:model.live="filters.stock">
                <option value="">Any stock level</option>
                <option value="low">At or below minimum</option>
            </x-sms.filter-select>
            <x-sms.filter-select label="Filter by status" wire:model.live="filters.status">
                <option value="">Any status</option>
                @foreach ($statuses as $s)
                    <option value="{{ $s->value }}">{{ $s->label() }}</option>
                @endforeach
            </x-sms.filter-select>
        </x-slot:filters>

        @foreach ($rows as $row)
            @php
                $qty = (float) ($row->balance?->quantity ?? 0);
                $low = $row->status === \App\Enums\ApprovalStatus::Approved && $qty <= (float) $row->min_stock;
            @endphp
            <tr wire:key="item-{{ $row->id }}">
                <td class="px-2 py-2.5 sm:px-3">
                    <a href="{{ route('sms.stock.item-details', ['item' => $row->id]) }}" wire:navigate class="font-medium hover:text-primary-600 hover:underline">{{ $row->name }}</a>
                    <span class="mt-0.5 block text-xs text-muted"><span class="font-mono">{{ $row->code }}</span> · {{ $row->category?->name }}</span>
                    @if ($row->status === \App\Enums\ApprovalStatus::Rejected && $row->rejection_reason)
                        <span class="mt-0.5 block text-xs text-danger">Rejected: {{ $row->rejection_reason }}</span>
                    @endif
                    {{-- On phones the status, value and actions live under the name instead of in their own columns. --}}
                    <div class="mt-1.5 space-y-1 md:hidden">
                        @if ($admin)
                            <span class="block text-xs text-muted tabular-nums">Value ₹{{ number_format((float) ($row->balance?->stock_value ?? 0), 2) }} · WAC ₹{{ number_format((float) ($row->balance?->wac ?? 0), 2) }}</span>
                        @endif
                        <x-sms.master-status :row="$row" />
                        <x-sms.master-actions :row="$row" approval align="start" />
                    </div>
                </td>
                <td class="whitespace-nowrap px-2 py-2.5 sm:px-3 text-right tabular-nums">
                    <span @class(['font-medium', 'text-danger' => $low])>{{ number_format($qty, 2) }}</span>
                    <span class="text-xs text-muted">{{ $row->uom?->name }}</span>
                    @if ($low) <x-icon name="exclamation-triangle" class="ml-0.5 inline size-4 text-danger" /><span class="sr-only">At or below minimum</span> @endif
                    <span class="mt-0.5 block text-xs text-muted">Min. {{ number_format((float) $row->min_stock, 2) }}</span>
                </td>
                @if ($admin)
                    <td class="hidden whitespace-nowrap px-2 py-2.5 text-right tabular-nums sm:px-3 md:table-cell">
                        ₹{{ number_format((float) ($row->balance?->stock_value ?? 0), 2) }}
                        <span class="mt-0.5 block text-xs text-muted">WAC ₹{{ number_format((float) ($row->balance?->wac ?? 0), 2) }}</span>
                    </td>
                @endif
                <td class="hidden px-2 py-2.5 sm:px-3 md:table-cell"><x-sms.master-status :row="$row" /></td>
                <td class="sms-sticky-end hidden px-2 py-2.5 sm:px-3 md:table-cell"><x-sms.master-actions :row="$row" approval /></td>
            </tr>
        @endforeach
    </x-sms.data-table>

    <x-modal wire="formOpen" :title="$editingId ? 'Edit item' : 'Add item'" size="xl">
        <form wire:submit="save" id="master-form" class="grid gap-4 sm:grid-cols-2">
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
        </form>
        <x-slot:footer>
            <x-button text="Cancel" color="secondary" outline wire:click="$set('formOpen', false)" />
            <x-button text="Save" type="submit" form="master-form" />
        </x-slot:footer>
    </x-modal>

    <x-sms.reject-modal noun="item" />
</div>
