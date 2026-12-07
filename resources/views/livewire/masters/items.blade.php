<div>
    <x-sms.page-header title="Items" description="Everything the stores hold. Stock and average cost come from the ledger and cannot be edited here. New items from the Stores team need an Admin's approval.">
        <x-slot:actions>
            @can('create', \App\Models\Item::class)
                <x-button text="Add item" icon="plus" wire:click="openCreate" />
            @endcan
        </x-slot:actions>
    </x-sms.page-header>

    <x-sms.data-table
        :columns="array_values(array_filter([
            ['key' => 'code', 'label' => 'Code', 'sortable' => true],
            ['key' => 'name', 'label' => 'Item', 'sortable' => true],
            ['key' => 'category', 'label' => 'Category'],
            ['key' => 'uom', 'label' => 'UOM'],
            ['key' => 'min', 'label' => 'Min. stock', 'sortable' => true, 'align' => 'right'],
            ['key' => 'stock', 'label' => 'In stock', 'align' => 'right'],
            $admin ? ['key' => 'wac', 'label' => 'WAC', 'align' => 'right'] : null,
            $admin ? ['key' => 'value', 'label' => 'Stock value', 'align' => 'right'] : null,
            ['key' => 'status', 'label' => 'Approval', 'sortable' => true],
            ['key' => 'active', 'label' => 'In use'],
            ['key' => 'actions', 'label' => 'Actions', 'align' => 'right', 'class' => 'sms-sticky-end'],
        ]))"
        :rows="$rows" :sort-by="$sortBy" :sort-dir="$sortDir" :term="$search" :chips="$chips" :per-page="$perPage"
        placeholder="Search code, item or category" empty-icon="cube" empty-title="No items yet" empty-description="Add the first item with its category, unit and minimum stock.">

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
            <x-sms.filter-select label="Filter by approval status" wire:model.live="filters.status">
                <option value="">Any approval status</option>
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
                <td class="whitespace-nowrap px-3 py-2.5 font-mono text-xs text-muted">{{ $row->code }}</td>
                <td class="px-3 py-2.5">
                    <span class="font-medium">{{ $row->name }}</span>
                    @if ($row->status === \App\Enums\ApprovalStatus::Rejected && $row->rejection_reason)
                        <span class="mt-0.5 block text-xs text-danger">Rejected: {{ $row->rejection_reason }}</span>
                    @endif
                </td>
                <td class="px-3 py-2.5 text-muted">{{ $row->category?->name }}</td>
                <td class="whitespace-nowrap px-3 py-2.5 text-muted">{{ $row->uom?->name }}</td>
                <td class="px-3 py-2.5 text-right tabular-nums text-muted">{{ number_format((float) $row->min_stock, 2) }}</td>
                <td class="whitespace-nowrap px-3 py-2.5 text-right tabular-nums">
                    <span @class(['font-medium', 'text-danger' => $low])>{{ number_format($qty, 2) }}</span>
                    @if ($low) <x-icon name="exclamation-triangle" class="ml-1 inline size-4 text-danger" /><span class="sr-only">At or below minimum</span> @endif
                </td>
                @if ($admin)
                    <td class="px-3 py-2.5 text-right tabular-nums">₹{{ number_format((float) ($row->balance?->wac ?? 0), 2) }}</td>
                    <td class="px-3 py-2.5 text-right tabular-nums">₹{{ number_format((float) ($row->balance?->stock_value ?? 0), 2) }}</td>
                @endif
                <td class="px-3 py-2.5"><x-sms.status-badge :status="$row->status" /></td>
                <td class="px-3 py-2.5"><x-sms.status-badge :status="$row->is_active ? 'active' : 'disabled'" /></td>
                <td class="sms-sticky-end whitespace-nowrap px-3 py-2.5 text-right"><x-sms.master-actions :row="$row" approval /></td>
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
        </form>
        <x-slot:footer>
            <x-button text="Cancel" color="secondary" outline wire:click="$set('formOpen', false)" />
            <x-button text="Save" type="submit" form="master-form" />
        </x-slot:footer>
    </x-modal>

    <x-sms.reject-modal noun="item" />
</div>
