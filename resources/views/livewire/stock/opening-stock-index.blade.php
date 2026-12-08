<div>
    <x-sms.page-header title="Opening Stock" description="The starting quantity and value of an item, entered once. After that, stock moves only through Inward and Outward.">
        <x-slot:actions>
            <x-sms.export-menu />
            @can('create', \App\Models\OpeningStock::class)
                <x-button text="Import from file" icon="arrow-up-tray" color="secondary" outline :href="route('sms.stock.opening.import')" wire:navigate />
                <x-button text="New opening stock" icon="plus" :href="route('sms.stock.opening.create')" wire:navigate />
            @endcan
        </x-slot:actions>
    </x-sms.page-header>

    <x-sms.data-table
        :columns="array_values(array_filter([
            ['key' => 'code', 'label' => 'Voucher', 'sortable' => true],
            ['key' => 'date', 'label' => 'Date', 'sortable' => true],
            ['key' => 'status', 'label' => 'Status', 'sortable' => true],
            ['key' => 'items', 'label' => 'Items', 'align' => 'right'],
            $admin ? ['key' => 'value', 'label' => 'Total value', 'align' => 'right'] : null,
            ['key' => 'by', 'label' => 'Entered by'],
            ['key' => 'entered', 'label' => 'Entered at', 'sortable' => true],
            ['key' => 'actions', 'label' => 'Actions', 'align' => 'right', 'class' => 'sms-sticky-end'],
        ]))"
        :rows="$rows" :sort-by="$sortBy" :sort-dir="$sortDir" :term="$search" :chips="$chips" :per-page="$perPage"
        placeholder="Search voucher or notes" empty-icon="flag" empty-title="No opening stock yet" empty-description="Enter the opening quantity and value of each item, then post it.">

        <x-slot:filters>
            <x-sms.filter-select label="Filter by status" wire:model.live="filters.status">
                <option value="">Any status</option>
                @foreach ($statuses as $s) <option value="{{ $s->value }}">{{ $s->label() }}</option> @endforeach
            </x-sms.filter-select>
            <x-sms.date-filter label="From" wire:model.live="filters.from" />
            <x-sms.date-filter label="To" wire:model.live="filters.to" />
        </x-slot:filters>

        @foreach ($rows as $row)
            <tr wire:key="os-{{ $row->id }}">
                <td class="whitespace-nowrap px-3 py-2.5 font-mono text-xs font-medium">{{ $row->code }}</td>
                <td class="whitespace-nowrap px-3 py-2.5">{{ $row->transaction_date?->format('d M Y') }}</td>
                <td class="px-3 py-2.5"><x-sms.status-badge :status="$row->status" /></td>
                <td class="px-3 py-2.5 text-right tabular-nums">{{ $row->lines_count }}</td>
                @if ($admin) <td class="px-3 py-2.5 text-right tabular-nums">₹{{ number_format((float) $row->lines_sum_total_value, 2) }}</td> @endif
                <td class="whitespace-nowrap px-3 py-2.5 text-muted">{{ $row->creator?->name }}</td>
                <td class="whitespace-nowrap px-3 py-2.5 text-muted">{{ $row->created_at?->format('d M Y H:i') }}</td>
                <td class="sms-sticky-end whitespace-nowrap px-3 py-2.5 text-right">
                    <x-sms.row-action :href="route('sms.stock.opening.show', $row->id)" wire:navigate>View</x-sms.row-action>
                    @can('update', $row)
                        <x-sms.row-action :href="route('sms.stock.opening.edit', $row->id)" wire:navigate>Edit</x-sms.row-action>
                    @endcan
                </td>
            </tr>
        @endforeach
    </x-sms.data-table>
</div>
