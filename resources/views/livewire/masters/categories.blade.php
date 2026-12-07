<div>
    <x-sms.page-header title="Categories" description="Groups items for filtering and reports. New categories from the Stores team need an Admin's approval.">
        <x-slot:actions>
            @can('create', \App\Models\Category::class)
                <x-button text="Add category" icon="plus" wire:click="openCreate" />
            @endcan
        </x-slot:actions>
    </x-sms.page-header>

    <x-sms.data-table
        :columns="[
            ['key' => 'code', 'label' => 'Code', 'sortable' => true],
            ['key' => 'name', 'label' => 'Category', 'sortable' => true],
            ['key' => 'items', 'label' => 'Items', 'sortable' => true, 'align' => 'right'],
            ['key' => 'status', 'label' => 'Approval', 'sortable' => true],
            ['key' => 'active', 'label' => 'In use'],
            ['key' => 'actions', 'label' => 'Actions', 'align' => 'right', 'class' => 'sms-sticky-end'],
        ]"
        :rows="$rows" :sort-by="$sortBy" :sort-dir="$sortDir" :term="$search" :chips="$chips" :per-page="$perPage"
        placeholder="Search code or name" empty-icon="tag" empty-title="No categories yet" empty-description="Add the first category, for example Bearings or Electrical.">

        <x-slot:filters>
            <x-sms.filter-select label="Filter by approval status" wire:model.live="filters.status">
                <option value="">Any approval status</option>
                @foreach ($statuses as $s)
                    <option value="{{ $s->value }}">{{ $s->label() }}</option>
                @endforeach
            </x-sms.filter-select>
        </x-slot:filters>

        @foreach ($rows as $row)
            <tr wire:key="cat-{{ $row->id }}">
                <td class="whitespace-nowrap px-3 py-2.5 font-mono text-xs text-muted">{{ $row->code }}</td>
                <td class="px-3 py-2.5">
                    <span class="font-medium">{{ $row->name }}</span>
                    @if ($row->description) <span class="block text-xs text-muted">{{ $row->description }}</span> @endif
                    @if ($row->status === \App\Enums\ApprovalStatus::Rejected && $row->rejection_reason)
                        <span class="mt-0.5 block text-xs text-danger">Rejected: {{ $row->rejection_reason }}</span>
                    @endif
                </td>
                <td class="px-3 py-2.5 text-right tabular-nums text-muted">{{ $row->items_count }}</td>
                <td class="px-3 py-2.5"><x-sms.status-badge :status="$row->status" /></td>
                <td class="px-3 py-2.5"><x-sms.status-badge :status="$row->is_active ? 'active' : 'disabled'" /></td>
                <td class="sms-sticky-end whitespace-nowrap px-3 py-2.5 text-right"><x-sms.master-actions :row="$row" approval /></td>
            </tr>
        @endforeach
    </x-sms.data-table>

    <x-modal wire="formOpen" :title="$editingId ? 'Edit category' : 'Add category'" size="md">
        <form wire:submit="save" id="master-form" class="space-y-3">
            <x-input wire:model="name" label="Category name *" autocomplete="off" />
            <x-textarea wire:model="description" label="Description" rows="2" />
        </form>
        <x-slot:footer>
            <x-button text="Cancel" color="secondary" outline wire:click="$set('formOpen', false)" />
            <x-button text="Save" type="submit" form="master-form" />
        </x-slot:footer>
    </x-modal>

    <x-sms.reject-modal noun="category" />
</div>
