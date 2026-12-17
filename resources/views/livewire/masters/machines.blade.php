<div>
    <x-sms.page-header title="Machines" description="A machine can serve several departments. Outward lines only offer the machines linked to the line's department.">
        <x-slot:actions>
            @can('create', \App\Models\Machine::class)
                <x-button text="Add machine" icon="plus" wire:click="openCreate" />
            @endcan
        </x-slot:actions>
    </x-sms.page-header>

    <x-sms.data-table
        :columns="[
            ['key' => 'code', 'label' => 'Code', 'sortable' => true],
            ['key' => 'name', 'label' => 'Machine', 'sortable' => true],
            ['key' => 'departments', 'label' => 'Departments'],
            ['key' => 'status', 'label' => 'Status', 'sortable' => true],
        ]"
        :rows="$rows" :sort-by="$sortBy" :sort-dir="$sortDir" :term="$search" :chips="$chips" :per-page="$perPage"
        placeholder="Search code, machine or department" empty-icon="cog-8-tooth" empty-title="No machines yet" empty-description="Add a machine and link it to the departments that use it.">

        <x-slot:filters>
            <x-sms.filter-select label="Filter by department" wire:model.live="filters.department">
                <option value="">All departments</option>
                @foreach ($departments as $d)
                    <option value="{{ $d->id }}">{{ $d->name }}</option>
                @endforeach
            </x-sms.filter-select>
            <x-sms.filter-select label="Filter by status" wire:model.live="filters.status">
                <option value="">Any status</option>
                <option value="active">Active</option>
                <option value="inactive">Inactive</option>
            </x-sms.filter-select>
        </x-slot:filters>

        @foreach ($rows as $row)
            <x-sms.row wire:key="mac-{{ $row->id }}">
                <td class="whitespace-nowrap px-3 py-2.5 font-mono text-xs text-muted">{{ $row->code }}</td>
                <td class="px-3 py-2.5"><button type="button" data-row-open wire:click="openView({{ $row->id }})" class="text-left font-medium hover:text-primary-600 hover:underline">{{ $row->name }}</button></td>
                <td class="px-3 py-2.5">
                    <div class="flex flex-wrap gap-1">
                        @foreach ($row->departments->sortBy('name') as $d)
                            <span class="rounded-full border border-line bg-surface-2 px-2 py-0.5 text-xs">{{ $d->name }}</span>
                        @endforeach
                    </div>
                </td>
                <td class="px-3 py-2.5"><x-sms.status-badge :status="$row->is_active ? 'active' : 'disabled'" /></td>
            </x-sms.row>
        @endforeach
    </x-sms.data-table>

    @php $v = $this->viewing; $v?->load('departments:id,name'); @endphp
    <x-sms.master-view :row="$v" title="Machine">
        @if ($v)
        <div class="sm:col-span-2"><dt class="text-xs text-muted">Departments that use it</dt><dd class="mt-0.5 text-ink">@forelse ($v->departments->sortBy('name') as $d) <span class="mr-1 inline-block rounded-full border border-line bg-surface-2 px-2 py-0.5 text-xs">{{ $d->name }}</span> @empty — @endforelse</dd></div>

        @endif
    </x-sms.master-view>

    <x-modal wire="formOpen" :title="$editingId ? 'Edit machine' : 'Add machine'" size="lg">
        <form wire:submit="save" id="master-form" class="space-y-4">
            <x-input wire:model="name" label="Machine name *" autocomplete="off" />
            <fieldset>
                <legend class="mb-1.5 text-sm font-medium text-ink">Departments that use this machine *</legend>
                <div class="max-h-56 space-y-1 overflow-y-auto rounded-md border border-line p-2">
                    @forelse ($departments as $d)
                        @if ($d->is_active || in_array((string) $d->id, $departmentIds, true))
                            <label class="flex cursor-pointer items-center gap-2 rounded px-2 py-1.5 text-sm hover:bg-surface-2" wire:key="dep-opt-{{ $d->id }}">
                                <input type="checkbox" wire:model="departmentIds" value="{{ $d->id }}" class="size-4 rounded border-line text-primary-600 focus:ring-primary-600">
                                <span>{{ $d->name }}</span>
                                @unless ($d->is_active) <span class="text-xs text-muted">(inactive)</span> @endunless
                            </label>
                        @endif
                    @empty
                        <p class="px-2 py-1.5 text-sm text-muted">Add a department first.</p>
                    @endforelse
                </div>
                @error('departmentIds') <p class="mt-1 text-sm text-danger">{{ $message }}</p> @enderror
            </fieldset>
        </form>
        <x-slot:footer>
            <x-button text="Cancel" color="secondary" outline wire:click="$set('formOpen', false)" />
            <x-button text="Save" type="submit" form="master-form" />
        </x-slot:footer>
    </x-modal>
</div>
