<div>
    <x-sms.page-header title="Departments" description="Every Outward voucher line names a department. Departments are deactivated, never deleted.">
        <x-slot:actions>
            @can('create', \App\Models\Department::class)
                <x-button text="Add department" icon="plus" wire:click="openCreate" />
            @endcan
        </x-slot:actions>
    </x-sms.page-header>

    <x-sms.data-table
        :columns="[
            ['key' => 'code', 'label' => 'Code', 'sortable' => true],
            ['key' => 'name', 'label' => 'Department', 'sortable' => true],
            ['key' => 'machines', 'label' => 'Machines', 'sortable' => true, 'align' => 'right'],
            ['key' => 'status', 'label' => 'Status', 'sortable' => true],
            ['key' => 'actions', 'label' => 'Actions', 'align' => 'right', 'class' => 'sms-sticky-end'],
        ]"
        :rows="$rows" :sort-by="$sortBy" :sort-dir="$sortDir" :term="$search" :chips="$chips" :per-page="$perPage"
        placeholder="Search code or name" empty-icon="building-office" empty-title="No departments yet" empty-description="Add the first department, for example Production or Maintenance.">

        <x-slot:filters>
            <x-sms.filter-select label="Filter by status" wire:model.live="filters.status">
                <option value="">Any status</option>
                <option value="active">Active</option>
                <option value="inactive">Inactive</option>
            </x-sms.filter-select>
        </x-slot:filters>

        @foreach ($rows as $row)
            <tr wire:key="dep-{{ $row->id }}">
                <td class="whitespace-nowrap px-3 py-2.5 font-mono text-xs text-muted">{{ $row->code }}</td>
                <td class="px-3 py-2.5 font-medium">{{ $row->name }}</td>
                <td class="px-3 py-2.5 text-right tabular-nums text-muted">{{ $row->machines_count }}</td>
                <td class="px-3 py-2.5"><x-sms.status-badge :status="$row->is_active ? 'active' : 'disabled'" /></td>
                <td class="sms-sticky-end whitespace-nowrap px-3 py-2.5 text-right"><x-sms.master-actions :row="$row" /></td>
            </tr>
        @endforeach
    </x-sms.data-table>

    <x-modal wire="formOpen" :title="$editingId ? 'Edit department' : 'Add department'" size="md">
        <form wire:submit="save" id="master-form" class="space-y-3">
            <x-input wire:model="name" label="Department name *" autocomplete="off" />
        </form>
        <x-slot:footer>
            <x-button text="Cancel" color="secondary" outline wire:click="$set('formOpen', false)" />
            <x-button text="Save" type="submit" form="master-form" />
        </x-slot:footer>
    </x-modal>
</div>
