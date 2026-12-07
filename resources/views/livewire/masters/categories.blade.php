<div>
    <x-sms.page-header title="Categories" description="Groups items for filtering and reports. New categories from the Stores team need an Admin's approval.">
        <x-slot:actions>
            @can('create', \App\Models\Category::class)
                <x-button text="Add category" icon="plus" wire:click="openCreate" />
            @endcan
        </x-slot:actions>
    </x-sms.page-header>

    <x-sms.data-table compact
        :columns="[
            ['key' => 'name', 'label' => 'Category', 'sortable' => true],
            ['key' => 'items', 'label' => 'Items', 'sortable' => true, 'align' => 'right'],
            ['key' => 'status', 'label' => 'Status', 'sortable' => true, 'class' => 'hidden md:table-cell'],
            ['key' => 'actions', 'label' => 'Actions', 'align' => 'right', 'class' => 'hidden md:table-cell'],
        ]"
        :rows="$rows" :sort-by="$sortBy" :sort-dir="$sortDir" :term="$search" :chips="$chips" :per-page="$perPage"
        placeholder="Search code or name" empty-icon="tag" empty-title="No categories yet" empty-description="Add the first category, for example Bearings or Electrical.">

        <x-slot:filters>
            <x-sms.filter-select label="Filter by status" wire:model.live="filters.status">
                <option value="">Any status</option>
                @foreach ($statuses as $s)
                    <option value="{{ $s->value }}">{{ $s->label() }}</option>
                @endforeach
            </x-sms.filter-select>
        </x-slot:filters>

        @foreach ($rows as $row)
            <tr wire:key="cat-{{ $row->id }}">
                <td class="px-2 py-2.5 sm:px-3">
                    <span class="font-medium">{{ $row->name }}</span>
                    <span class="mt-0.5 block text-xs text-muted"><span class="font-mono">{{ $row->code }}</span>@if ($row->description) · {{ $row->description }}@endif</span>
                    @if ($row->status === \App\Enums\ApprovalStatus::Rejected && $row->rejection_reason)
                        <span class="mt-0.5 block text-xs text-danger">Rejected: {{ $row->rejection_reason }}</span>
                    @endif
                    <div class="mt-1.5 space-y-1 md:hidden">
                        <x-sms.master-status :row="$row" />
                        <x-sms.master-actions :row="$row" approval align="start" />
                    </div>
                </td>
                <td class="px-2 py-2.5 sm:px-3 text-right tabular-nums text-muted">{{ $row->items_count }}</td>
                <td class="hidden px-2 py-2.5 sm:px-3 md:table-cell"><x-sms.master-status :row="$row" /></td>
                <td class="sms-sticky-end hidden px-2 py-2.5 sm:px-3 md:table-cell"><x-sms.master-actions :row="$row" approval /></td>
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
