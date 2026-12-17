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
            ['key' => 'items', 'label' => 'Items'],
            $admin ? ['key' => 'value', 'label' => 'Issue value', 'align' => 'right'] : null,
        ]))"
        :rows="$rows" :sort-by="$sortBy" :sort-dir="$sortDir" :term="$search" :chips="$chips" :per-page="$perPage"
        placeholder="Search voucher, department, item or category" empty-icon="arrow-up-tray" empty-title="No outward vouchers yet" empty-description="Record the first issue of material to a department.">

        <x-slot:filters>
            <div class="w-40 max-w-full"><x-select.styled wire:model.live="filters.department" searchable :options="$departments->map(fn ($d) => ['label' => $d->name, 'value' => (string) $d->id])->all()" select="label:label|value:value" placeholder="All departments" /></div>
            <div class="w-44 max-w-full"><x-select.styled wire:model.live="filters.item" searchable :options="$items->map(fn ($i) => ['label' => $i->code.' – '.$i->name, 'value' => (string) $i->id])->all()" select="label:label|value:value" placeholder="All items" aria-label="Filter by item" /></div>
            <x-sms.filter-select label="Filter by status" wire:model.live="filters.status">
                <option value="">Any status</option>
                @foreach ($statuses as $s) <option value="{{ $s->value }}">{{ $s->label() }}</option> @endforeach
            </x-sms.filter-select>
            <x-sms.date-filter label="From" wire:model.live="filters.from" />
            <x-sms.date-filter label="To" wire:model.live="filters.to" />
        </x-slot:filters>

        @foreach ($rows as $row)
            <x-sms.row wire:key="out-{{ $row->id }}">
                <td class="whitespace-nowrap px-3 py-2.5 font-mono text-xs font-medium"><a data-row-open href="{{ route('sms.stock.outward.show', $row->id) }}" wire:navigate class="hover:text-primary-600 hover:underline">{{ $row->code }}</a></td>
                <td class="whitespace-nowrap px-3 py-2.5">{{ $row->transaction_date?->format('d M Y') }}</td>
                <td class="px-3 py-2.5">{{ $row->department?->name }}</td>
                <td class="px-3 py-2.5 text-muted">{{ $row->requested_by }}</td>
                <td class="px-3 py-2.5"><x-sms.status-badge :status="$row->status" /></td>
                <td class="px-3 py-2.5">
                    @php $its = $row->lines->pluck('item')->filter()->unique('id')->values(); @endphp
                    @foreach ($its->take(2) as $it)
                        <x-sms.item-link :id="$it->id" class="block max-w-[14rem] truncate">{{ $it->name }}</x-sms.item-link>
                    @endforeach
                    @if ($its->count() > 2) <span class="text-xs text-muted">+{{ $its->count() - 2 }} more</span> @endif
                </td>
                @if ($admin) <td class="px-3 py-2.5 text-right tabular-nums">₹{{ number_format((float) $row->lines_sum_issue_value, 2) }}</td> @endif
            </x-sms.row>
        @endforeach
    </x-sms.data-table>

    <livewire:record-popup />
</div>
