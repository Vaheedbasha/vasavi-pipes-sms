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
            ['key' => 'items', 'label' => 'Items'],
            $admin ? ['key' => 'total', 'label' => 'Total', 'align' => 'right'] : null,
        ]))"
        :rows="$rows" :sort-by="$sortBy" :sort-dir="$sortDir" :term="$search" :chips="$chips" :per-page="$perPage"
        placeholder="Search voucher, supplier, item or category" empty-icon="arrow-down-tray" empty-title="No inward entries yet" empty-description="Record the first receipt from a supplier.">

        <x-slot:filters>
            <div class="w-40 max-w-full"><x-select.styled wire:model.live="filters.supplier" searchable :options="$suppliers->map(fn ($s) => ['label' => $s->name, 'value' => (string) $s->id])->all()" select="label:label|value:value" placeholder="All suppliers" /></div>
            <div class="w-44 max-w-full"><x-select.styled wire:model.live="filters.item" searchable :options="$items->map(fn ($i) => ['label' => $i->code.' – '.$i->name, 'value' => (string) $i->id])->all()" select="label:label|value:value" placeholder="All items" aria-label="Filter by item" /></div>
            <x-sms.filter-select label="Filter by status" wire:model.live="filters.status">
                <option value="">Any status</option>
                @foreach ($statuses as $s) <option value="{{ $s->value }}">{{ $s->label() }}</option> @endforeach
            </x-sms.filter-select>
            <x-sms.date-filter label="From" wire:model.live="filters.from" />
            <x-sms.date-filter label="To" wire:model.live="filters.to" />
        </x-slot:filters>

        @foreach ($rows as $row)
            <x-sms.row wire:key="inw-{{ $row->id }}">
                <td class="whitespace-nowrap px-3 py-2.5 font-mono text-xs font-medium"><a data-row-open href="{{ route('sms.stock.inward.show', $row->id) }}" wire:navigate class="hover:text-primary-600 hover:underline">{{ $row->code }}</a></td>
                <td class="whitespace-nowrap px-3 py-2.5">{{ $row->transaction_date?->format('d M Y') }}</td>
                <td class="px-3 py-2.5">@if ($row->supplier)<button type="button" wire:click="$dispatch('modal-open', { modal: 'supplier', id: {{ $row->supplier->id }} })" class="text-left font-medium text-primary-600 hover:underline">{{ $row->supplier->name }}</button>@endif</td>
                <td class="whitespace-nowrap px-3 py-2.5 text-muted">{{ $row->invoice_number }}</td>
                <td class="px-3 py-2.5"><x-sms.status-badge :status="$row->status" /></td>
                <td class="px-3 py-2.5">
                    @php $its = $row->lines->pluck('item')->filter()->unique('id')->values(); @endphp
                    @foreach ($its->take(2) as $it)
                        <x-sms.item-link :id="$it->id" class="block max-w-[14rem] truncate">{{ $it->name }}</x-sms.item-link>
                    @endforeach
                    @if ($its->count() > 2) <span class="text-xs text-muted">+{{ $its->count() - 2 }} more</span> @endif
                </td>
                @if ($admin) <td class="px-3 py-2.5 text-right tabular-nums">₹{{ number_format((float) $row->lines_sum_line_total, 2) }}</td> @endif
            </x-sms.row>
        @endforeach
    </x-sms.data-table>

    <livewire:record-popup />
</div>
