<div>
    <x-sms.page-header title="Inward" description="Material received from a supplier. Save a draft, then post it to add the quantities to stock.">
        <x-slot:actions>
            <x-sms.export-menu />
            @can('create', \App\Models\InwardTransaction::class)
                <x-button text="New inward" icon="plus" :href="route('sms.stock.inward.create')" wire:navigate />
            @endcan
        </x-slot:actions>
    </x-sms.page-header>

    <x-sms.data-table
        :columns="array_values(array_filter([
            ['key' => 'code', 'label' => 'Voucher', 'sortable' => true],
            ['key' => 'date', 'label' => 'Received', 'sortable' => true],
            ['key' => 'supplier', 'label' => 'Supplier'],
            ['key' => 'invoice', 'label' => 'Invoice no.'],
            ['key' => 'status', 'label' => 'Status', 'sortable' => true],
            ['key' => 'items', 'label' => 'Items', 'align' => 'right'],
            $admin ? ['key' => 'total', 'label' => 'Total', 'align' => 'right'] : null,
            ['key' => 'by', 'label' => 'Entered by'],
            ['key' => 'actions', 'label' => 'Actions', 'align' => 'right', 'class' => 'sms-sticky-end'],
        ]))"
        :rows="$rows" :sort-by="$sortBy" :sort-dir="$sortDir" :term="$search" :chips="$chips" :per-page="$perPage"
        placeholder="Search voucher, invoice or supplier" empty-icon="arrow-down-tray" empty-title="No inward entries yet" empty-description="Record the first receipt from a supplier.">

        <x-slot:filters>
            <x-sms.filter-select label="Filter by supplier" wire:model.live="filters.supplier" class="max-w-[12rem]">
                <option value="">All suppliers</option>
                @foreach ($suppliers as $s) <option value="{{ $s->id }}">{{ $s->name }}</option> @endforeach
            </x-sms.filter-select>
            <x-sms.filter-select label="Filter by status" wire:model.live="filters.status">
                <option value="">Any status</option>
                @foreach ($statuses as $s) <option value="{{ $s->value }}">{{ $s->label() }}</option> @endforeach
            </x-sms.filter-select>
            <x-sms.date-filter label="From" wire:model.live="filters.from" />
            <x-sms.date-filter label="To" wire:model.live="filters.to" />
        </x-slot:filters>

        @foreach ($rows as $row)
            <tr wire:key="inw-{{ $row->id }}">
                <td class="whitespace-nowrap px-3 py-2.5 font-mono text-xs font-medium">{{ $row->code }}</td>
                <td class="whitespace-nowrap px-3 py-2.5">{{ $row->transaction_date?->format('d M Y') }}</td>
                <td class="px-3 py-2.5">{{ $row->supplier?->name }}</td>
                <td class="whitespace-nowrap px-3 py-2.5 text-muted">{{ $row->invoice_number }}</td>
                <td class="px-3 py-2.5"><x-sms.status-badge :status="$row->status" /></td>
                <td class="px-3 py-2.5 text-right tabular-nums">{{ $row->lines_count }}</td>
                @if ($admin) <td class="px-3 py-2.5 text-right tabular-nums">₹{{ number_format((float) $row->lines_sum_line_total, 2) }}</td> @endif
                <td class="whitespace-nowrap px-3 py-2.5 text-muted">{{ $row->creator?->name }}</td>
                <td class="sms-sticky-end whitespace-nowrap px-3 py-2.5 text-right">
                    <x-sms.row-action :href="route('sms.stock.inward.show', $row->id)" wire:navigate>View</x-sms.row-action>
                    @can('update', $row)
                        <x-sms.row-action :href="route('sms.stock.inward.edit', $row->id)" wire:navigate>Edit</x-sms.row-action>
                    @endcan
                </td>
            </tr>
        @endforeach
    </x-sms.data-table>
</div>
