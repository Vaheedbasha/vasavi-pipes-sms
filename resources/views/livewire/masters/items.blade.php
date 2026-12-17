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
            <x-sms.row wire:key="item-{{ $row->id }}">
                <td class="px-2 py-2.5 sm:px-3">
                    <button type="button" data-row-open wire:click="openView({{ $row->id }})" class="text-left font-medium hover:text-primary-600 hover:underline">{{ $row->name }}</button>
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
                        <x-sms.master-quick :row="$row" />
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
                <td class="hidden px-2 py-2.5 sm:px-3 md:table-cell"><x-sms.master-status :row="$row" /><x-sms.master-quick :row="$row" /></td>
            </x-sms.row>
        @endforeach
    </x-sms.data-table>

    @php $v = $this->viewing; $v?->load(['category:id,name', 'uom:id,name', 'balance' => fn ($q) => $admin ? $q : $q->select('item_id', 'quantity')]); @endphp
    <x-sms.master-view :row="$v" title="Item" approval>
        @if ($v)
        <div><dt class="text-xs text-muted">Category</dt><dd class="mt-0.5 text-ink">{{ $v->category?->name }}</dd></div>
        <div><dt class="text-xs text-muted">Unit of measure</dt><dd class="mt-0.5 text-ink">{{ $v->uom?->name }}</dd></div>
        <div><dt class="text-xs text-muted">In stock</dt><dd class="mt-0.5 text-ink">{{ number_format((float) ($v->balance?->quantity ?? 0), 2) }} {{ $v->uom?->name }}</dd></div>
        <div><dt class="text-xs text-muted">Minimum stock</dt><dd class="mt-0.5 text-ink">{{ number_format((float) $v->min_stock, 2) }} {{ $v->uom?->name }}</dd></div>
        @if ($admin)
        <div><dt class="text-xs text-muted">Stock value</dt><dd class="mt-0.5 text-ink">₹{{ number_format((float) ($v->balance?->stock_value ?? 0), 2) }}</dd></div>
        <div><dt class="text-xs text-muted">Average cost (WAC)</dt><dd class="mt-0.5 text-ink">₹{{ number_format((float) ($v->balance?->wac ?? 0), 2) }}</dd></div>
        @endif
        <div class="sm:col-span-2"><dt class="text-xs text-muted">Description</dt><dd class="mt-0.5 text-ink">{{ $v->description ?: 'No description added.' }}</dd></div>

        @endif
        <x-slot:extra>
            @if ($v)
            <x-button text="Open Item Details" icon="magnifying-glass" color="secondary" outline :href="route('sms.stock.item-details', ['item' => $v->id])" wire:navigate />
            @endif
        </x-slot:extra>
    </x-sms.master-view>

    <x-modal wire="formOpen" :title="$editingId ? 'Edit item' : 'Add item'" size="xl">
        <form wire:submit="save" id="master-form" class="grid gap-4 sm:grid-cols-2">
            @include('livewire.masters._item-fields')
        </form>
        <x-slot:footer>
            <x-button text="Cancel" color="secondary" outline wire:click="$set('formOpen', false)" />
            <x-button text="Save" type="submit" form="master-form" />
        </x-slot:footer>
    </x-modal>

    <x-sms.reject-modal noun="item" />
</div>
