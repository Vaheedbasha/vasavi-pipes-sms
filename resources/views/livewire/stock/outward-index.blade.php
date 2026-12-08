<div>
    <x-sms.page-header title="Outward" description="Material issued to a department. Every voucher needs an attachment before it can be posted.">
        <x-slot:actions>
            <x-sms.export-menu />
            @can('create', \App\Models\OutwardVoucher::class)
                <x-button text="New outward" icon="plus" :href="route('sms.stock.outward.create')" wire:navigate />
            @endcan
        </x-slot:actions>
    </x-sms.page-header>

    <x-sms.data-table
        :columns="array_values(array_filter([
            ['key' => 'code', 'label' => 'Voucher', 'sortable' => true],
            ['key' => 'date', 'label' => 'Issued', 'sortable' => true],
            ['key' => 'department', 'label' => 'Department'],
            ['key' => 'requested', 'label' => 'Requested by'],
            ['key' => 'status', 'label' => 'Status', 'sortable' => true],
            ['key' => 'items', 'label' => 'Items', 'align' => 'right'],
            $admin ? ['key' => 'value', 'label' => 'Issue value', 'align' => 'right'] : null,
            ['key' => 'by', 'label' => 'Issued by'],
            ['key' => 'actions', 'label' => 'Actions', 'align' => 'right', 'class' => 'sms-sticky-end'],
        ]))"
        :rows="$rows" :sort-by="$sortBy" :sort-dir="$sortDir" :term="$search" :chips="$chips" :per-page="$perPage"
        placeholder="Search voucher, department or requester" empty-icon="arrow-up-tray" empty-title="No outward vouchers yet" empty-description="Record the first issue of material to a department.">

        <x-slot:filters>
            <x-sms.filter-select label="Filter by department" wire:model.live="filters.department" class="max-w-[12rem]">
                <option value="">All departments</option>
                @foreach ($departments as $d) <option value="{{ $d->id }}">{{ $d->name }}</option> @endforeach
            </x-sms.filter-select>
            <x-sms.filter-select label="Filter by status" wire:model.live="filters.status">
                <option value="">Any status</option>
                @foreach ($statuses as $s) <option value="{{ $s->value }}">{{ $s->label() }}</option> @endforeach
            </x-sms.filter-select>
            <x-sms.date-filter label="From" wire:model.live="filters.from" />
            <x-sms.date-filter label="To" wire:model.live="filters.to" />
        </x-slot:filters>

        @foreach ($rows as $row)
            <tr wire:key="out-{{ $row->id }}">
                <td class="whitespace-nowrap px-3 py-2.5 font-mono text-xs font-medium">{{ $row->code }}</td>
                <td class="whitespace-nowrap px-3 py-2.5">{{ $row->transaction_date?->format('d M Y') }}</td>
                <td class="px-3 py-2.5">{{ $row->department?->name }}</td>
                <td class="px-3 py-2.5 text-muted">{{ $row->requested_by }}</td>
                <td class="px-3 py-2.5"><x-sms.status-badge :status="$row->status" /></td>
                <td class="px-3 py-2.5 text-right tabular-nums">{{ $row->lines_count }}</td>
                @if ($admin) <td class="px-3 py-2.5 text-right tabular-nums">₹{{ number_format((float) $row->lines_sum_issue_value, 2) }}</td> @endif
                <td class="whitespace-nowrap px-3 py-2.5 text-muted">{{ $row->creator?->name }}</td>
                <td class="sms-sticky-end whitespace-nowrap px-3 py-2.5 text-right">
                    <x-sms.row-action :href="route('sms.stock.outward.show', $row->id)" wire:navigate>View</x-sms.row-action>
                    @can('update', $row)
                        <x-sms.row-action :href="route('sms.stock.outward.edit', $row->id)" wire:navigate>Edit</x-sms.row-action>
                    @endcan
                </td>
            </tr>
        @endforeach
    </x-sms.data-table>
</div>
