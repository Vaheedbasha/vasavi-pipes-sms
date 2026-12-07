<div>
    <x-sms.page-header title="Suppliers" description="Who the stores buy from. New suppliers from the Stores team need an Admin's approval before they can be used on Inward.">
        <x-slot:actions>
            @can('create', \App\Models\Supplier::class)
                <x-button text="Add supplier" icon="plus" wire:click="openCreate" />
            @endcan
        </x-slot:actions>
    </x-sms.page-header>

    <x-sms.data-table
        :columns="[
            ['key' => 'code', 'label' => 'Code', 'sortable' => true],
            ['key' => 'name', 'label' => 'Supplier', 'sortable' => true],
            ['key' => 'contact', 'label' => 'Contact', 'sortable' => true],
            ['key' => 'gstin', 'label' => 'GSTIN'],
            ['key' => 'status', 'label' => 'Approval', 'sortable' => true],
            ['key' => 'active', 'label' => 'In use'],
            ['key' => 'actions', 'label' => 'Actions', 'align' => 'right', 'class' => 'sms-sticky-end'],
        ]"
        :rows="$rows" :sort-by="$sortBy" :sort-dir="$sortDir" :term="$search" :chips="$chips" :per-page="$perPage"
        placeholder="Search name, contact, phone or GSTIN" empty-icon="building-storefront" empty-title="No suppliers yet" empty-description="Add the first supplier with its contact person, phone and address.">

        <x-slot:filters>
            <x-sms.filter-select label="Filter by approval status" wire:model.live="filters.status">
                <option value="">Any approval status</option>
                @foreach ($statuses as $s)
                    <option value="{{ $s->value }}">{{ $s->label() }}</option>
                @endforeach
            </x-sms.filter-select>
        </x-slot:filters>

        @foreach ($rows as $row)
            <tr wire:key="sup-{{ $row->id }}">
                <td class="whitespace-nowrap px-3 py-2.5 font-mono text-xs text-muted">{{ $row->code }}</td>
                <td class="px-3 py-2.5">
                    <span class="font-medium">{{ $row->name }}</span>
                    @if ($row->status === \App\Enums\ApprovalStatus::Rejected && $row->rejection_reason)
                        <span class="mt-0.5 block text-xs text-danger">Rejected: {{ $row->rejection_reason }}</span>
                    @endif
                </td>
                <td class="px-3 py-2.5">{{ $row->contact_person }}<span class="block text-xs text-muted">{{ $row->phone }}</span></td>
                <td class="whitespace-nowrap px-3 py-2.5 font-mono text-xs">{{ $row->gstin ?: '—' }}</td>
                <td class="px-3 py-2.5"><x-sms.status-badge :status="$row->status" /></td>
                <td class="px-3 py-2.5"><x-sms.status-badge :status="$row->is_active ? 'active' : 'disabled'" /></td>
                <td class="sms-sticky-end whitespace-nowrap px-3 py-2.5 text-right"><x-sms.master-actions :row="$row" approval /></td>
            </tr>
        @endforeach
    </x-sms.data-table>

    <x-modal wire="formOpen" :title="$editingId ? 'Edit supplier' : 'Add supplier'" size="2xl">
        <form wire:submit="save" id="master-form" class="grid gap-4 sm:grid-cols-2">
            <div class="sm:col-span-2"><x-input wire:model="name" label="Supplier name *" autocomplete="off" /></div>
            <x-input wire:model="contact_person" label="Contact person *" autocomplete="off" />
            <x-input wire:model="phone" type="tel" label="Phone *" autocomplete="off" />
            <x-input wire:model="email" type="email" label="Email" autocomplete="off" />
            <x-input wire:model="gstin" label="GSTIN" hint="15 characters, optional" autocomplete="off" />
            <div class="sm:col-span-2"><x-textarea wire:model="address" label="Address *" rows="3" /></div>
        </form>
        <x-slot:footer>
            <x-button text="Cancel" color="secondary" outline wire:click="$set('formOpen', false)" />
            <x-button text="Save" type="submit" form="master-form" />
        </x-slot:footer>
    </x-modal>

    <x-sms.reject-modal noun="supplier" />
</div>
