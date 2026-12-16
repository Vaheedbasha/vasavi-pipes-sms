<div>
    <x-sms.page-header title="Stock Ledger" description="Every change to stock, newest first. Entries are permanent: a mistake is corrected by a reversal, never by editing a line.">
        <x-slot:actions>
            <x-sms.export-menu />
        </x-slot:actions>
    </x-sms.page-header>

    <x-sms.data-table
        :columns="array_values(array_filter([
            ['key' => 'date', 'label' => 'Date', 'sortable' => true],
            ['key' => 'entered', 'label' => 'Entered', 'sortable' => true],
            ['key' => 'item', 'label' => 'Item'],
            ['key' => 'type', 'label' => 'Type'],
            ['key' => 'ref', 'label' => 'Reference'],
            ['key' => 'in', 'label' => 'In', 'align' => 'right'],
            ['key' => 'out', 'label' => 'Out', 'align' => 'right'],
            ['key' => 'balance', 'label' => 'Balance', 'align' => 'right'],
            $admin ? ['key' => 'cost', 'label' => 'Unit cost', 'align' => 'right'] : null,
            $admin ? ['key' => 'change', 'label' => 'Value change', 'align' => 'right'] : null,
            $admin ? ['key' => 'value', 'label' => 'Stock value', 'align' => 'right'] : null,
        ]))"
        :rows="$rows" :sort-by="$sortBy" :sort-dir="$sortDir" :term="$search" :chips="$chips" :per-page="$perPage"
        :per-page-options="[25, 50, 100]" placeholder="Search item code or name" empty-icon="book-open" empty-title="No stock movements yet"
        empty-description="Opening Stock, Inward and Outward postings will appear here.">

        <x-slot:filters>
            <x-sms.filter-select label="Filter by item" wire:model.live="filters.item" class="max-w-[12rem]">
                <option value="">All items</option>
                @foreach ($items as $i) <option value="{{ $i->id }}">{{ $i->code }} – {{ $i->name }}</option> @endforeach
            </x-sms.filter-select>
            <x-sms.filter-select label="Filter by type" wire:model.live="filters.type">
                <option value="">All types</option>
                @foreach ($types as $t) <option value="{{ $t->value }}">{{ $t->label() }}</option> @endforeach
            </x-sms.filter-select>
            <x-sms.date-filter label="From" wire:model.live="filters.from" />
            <x-sms.date-filter label="To" wire:model.live="filters.to" />
        </x-slot:filters>

        @foreach ($rows as $m)
            <tr wire:key="mv-{{ $m->id }}">
                <td class="whitespace-nowrap px-2 py-2.5">{{ $m->transaction_date?->format('d M Y') }}</td>
                <td class="px-2 py-2.5 text-muted"><span class="whitespace-nowrap">{{ $m->entered_at?->format('d M Y') }}</span><span class="block text-xs">{{ $m->entered_at?->format('H:i') }} · {{ $m->user?->name }}</span></td>
                <td class="px-2 py-2.5"><a href="{{ route('sms.stock.item-details', ['item' => $m->item_id]) }}" wire:navigate class="font-medium hover:text-primary-600 hover:underline">{{ $m->item?->name }}</a><span class="block font-mono text-xs text-muted">{{ $m->item?->code }}</span></td>
                <td class="whitespace-nowrap px-2 py-2.5"><x-sms.status-badge :status="$m->movement_type->value" /></td>
                <td class="whitespace-nowrap px-2 py-2.5 font-mono text-xs text-muted">{{ $m->source?->code ?? '—' }}</td>
                <td class="px-2 py-2.5 text-right tabular-nums">{{ (float) $m->quantity_in > 0 ? number_format((float) $m->quantity_in, 2) : '' }}</td>
                <td class="px-2 py-2.5 text-right tabular-nums">{{ (float) $m->quantity_out > 0 ? number_format((float) $m->quantity_out, 2) : '' }}</td>
                <td class="px-2 py-2.5 text-right tabular-nums font-medium">{{ number_format((float) $m->balance_after, 2) }}</td>
                @if ($admin)
                    <td class="px-2 py-2.5 text-right tabular-nums">₹{{ number_format((float) $m->unit_cost, 2) }}</td>
                    <td class="px-2 py-2.5 text-right tabular-nums">{{ (float) $m->value_change < 0 ? '−' : '' }}₹{{ number_format(abs((float) $m->value_change), 2) }}</td>
                    <td class="px-2 py-2.5 text-right tabular-nums">₹{{ number_format((float) $m->value_after, 2) }}</td>
                @endif
            </tr>
        @endforeach
    </x-sms.data-table>
</div>
