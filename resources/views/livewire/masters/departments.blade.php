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
            <x-sms.row wire:key="dep-{{ $row->id }}">
                <td class="whitespace-nowrap px-3 py-2.5 font-mono text-xs text-muted">{{ $row->code }}</td>
                <td class="px-3 py-2.5"><button type="button" data-row-open wire:click="openView({{ $row->id }})" class="text-left font-medium hover:text-primary-600 hover:underline">{{ $row->name }}</button></td>
                <td class="px-3 py-2.5 text-right tabular-nums text-muted">{{ $row->machines_count }}</td>
                <td class="px-3 py-2.5"><x-sms.status-badge :status="$row->is_active ? 'active' : 'disabled'" /></td>
            </x-sms.row>
        @endforeach
    </x-sms.data-table>

    @php $v = $this->viewing; $v?->load('machines:id,name'); @endphp
    <x-sms.master-view :row="$v" title="Department">
        @if ($v)
        <div class="sm:col-span-2"><dt class="text-xs text-muted">Machines used here</dt><dd class="mt-0.5 text-ink">@forelse ($v->machines->sortBy('name') as $m) <span class="mr-1 inline-block rounded-full border border-line bg-surface-2 px-2 py-0.5 text-xs">{{ $m->name }}</span> @empty — @endforelse</dd></div>

        @endif
    </x-sms.master-view>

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
