<div>
    <x-sms.page-header title="Units of Measure" description="The only units an item can use. An item keeps one fixed unit; units are deactivated, never deleted.">
        <x-slot:actions>
            @can('create', \App\Models\Uom::class)
                <x-button text="Add unit" icon="plus" wire:click="openCreate" />
            @endcan
        </x-slot:actions>
    </x-sms.page-header>

    <x-sms.data-table
        :columns="[
            ['key' => 'name', 'label' => 'Unit', 'sortable' => true],
            ['key' => 'items', 'label' => 'Items using it', 'sortable' => true, 'align' => 'right'],
            ['key' => 'status', 'label' => 'Status', 'sortable' => true],
        ]"
        :rows="$rows" :sort-by="$sortBy" :sort-dir="$sortDir" :term="$search" :chips="$chips" :per-page="$perPage"
        placeholder="Search units" empty-icon="scale" empty-title="No units yet" empty-description="Add the first unit of measure (for example Nos, Kg, Mtr).">

        <x-slot:filters>
            <x-sms.filter-select label="Filter by status" wire:model.live="filters.status">
                <option value="">Any status</option>
                <option value="active">Active</option>
                <option value="inactive">Inactive</option>
            </x-sms.filter-select>
        </x-slot:filters>

        @foreach ($rows as $row)
            <x-sms.row wire:key="uom-{{ $row->id }}">
                <td class="whitespace-nowrap px-3 py-2.5"><button type="button" data-row-open wire:click="openView({{ $row->id }})" class="text-left font-medium hover:text-primary-600 hover:underline">{{ $row->name }}</button></td>
                <td class="px-3 py-2.5 text-right tabular-nums text-muted">{{ $row->items_count }}</td>
                <td class="px-3 py-2.5"><x-sms.status-badge :status="$row->is_active ? 'active' : 'disabled'" /></td>
            </x-sms.row>
        @endforeach
    </x-sms.data-table>

    @php $v = $this->viewing; $v?->loadCount('items'); @endphp
    <x-sms.master-view :row="$v" title="Unit of measure">
        @if ($v)
        <div><dt class="text-xs text-muted">Items using this unit</dt><dd class="mt-0.5 text-ink">{{ $v->items_count }}</dd></div>

        @endif
    </x-sms.master-view>

    <x-modal wire="formOpen" :title="$editingId ? 'Edit unit' : 'Add unit'" size="md">
        <form wire:submit="save" id="master-form" class="space-y-3">
            <x-input wire:model="name" label="Unit of measure *" hint="For example Nos, Kg, Mtr, Ltr" autocomplete="off" />
        </form>
        <x-slot:footer>
            <x-button text="Cancel" color="secondary" outline wire:click="$set('formOpen', false)" />
            <x-button text="Save" type="submit" form="master-form" />
        </x-slot:footer>
    </x-modal>
</div>
