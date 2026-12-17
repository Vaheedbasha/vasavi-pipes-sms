<div>
    <x-sms.voucher-header :voucher="$voucher" noun="Inward" :back="$embedded ? null : route('sms.stock.inward')" back-label="Inward">
        @can('update', $voucher)
            @if ($embedded)
                <x-button text="Edit" icon="pencil-square" color="secondary" outline wire:click="$dispatch('modal-open', { modal: 'inward-form', id: {{ $voucher->id }} })" />
            @else
                <x-button text="Edit" icon="pencil-square" color="secondary" outline :href="route('sms.stock.inward.edit', $voucher->id)" wire:navigate />
            @endif
        @endcan
        @can('delete', $voucher) <x-button text="Delete draft" icon="trash" color="red" outline wire:click="askDelete" /> @endcan
        @can('reverse', $voucher) <x-button text="Reverse" icon="arrow-uturn-left" color="red" outline wire:click="openReverse" /> @endcan
        @can('post', $voucher) <x-button text="Post to stock" icon="check-badge" color="green" wire:click="askPost" /> @endcan
    </x-sms.voucher-header>

    <x-sms.panel title="Details" class="mb-5">
        <dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <x-sms.fact label="Supplier">{{ $voucher->supplier?->name }}<span class="block font-mono text-xs text-muted">{{ $voucher->supplier?->code }}</span></x-sms.fact>
            <x-sms.fact label="Invoice">{{ $voucher->invoice_number }}<span class="block text-xs text-muted">dated {{ $voucher->invoice_date->format('d M Y') }}</span></x-sms.fact>
            <x-sms.fact label="Received on">{{ $voucher->transaction_date->format('d M Y') }}</x-sms.fact>
            @if ($admin) <x-sms.fact label="Invoice total">@if ($voucher->invoice_total !== null) ₹{{ number_format((float) $voucher->invoice_total, 2) }} @endif</x-sms.fact> @endif
            <x-sms.fact label="Entered by">{{ $voucher->creator?->name }}</x-sms.fact>
            <x-sms.fact label="Entered at">{{ $voucher->created_at?->format('d M Y H:i') }}</x-sms.fact>
            <x-sms.fact label="Posted">@if ($voucher->posted_at) {{ $voucher->posted_at->format('d M Y H:i') }} by {{ $voucher->poster?->name }} @endif</x-sms.fact>
            <x-sms.fact label="Notes" class="sm:col-span-2 lg:col-span-4">{{ $voucher->notes }}</x-sms.fact>
        </dl>
    </x-sms.panel>

    <x-sms.data-table-lite title="Items" :columns="array_values(array_filter([
        ['label' => 'Item'], ['label' => 'Unit'], ['label' => 'Quantity', 'align' => 'right'],
        $admin ? ['label' => 'Item total', 'align' => 'right'] : null,
        $admin ? ['label' => 'Unit cost', 'align' => 'right'] : null,
    ]))">
        @foreach ($lines as $line)
            <tr wire:key="l-{{ $line->id }}">
                <td class="px-3 py-2.5">@if ($line->item)<x-sms.item-link :id="$line->item->id" class="font-medium">{{ $line->item->name }}</x-sms.item-link>@endif<span class="block font-mono text-xs text-muted">{{ $line->item?->code }}</span></td>
                <td class="px-3 py-2.5 text-muted">{{ $line->uom?->name }}</td>
                <td class="px-3 py-2.5 text-right tabular-nums">{{ number_format((float) $line->quantity, 2) }}</td>
                @if ($admin)
                    <td class="px-3 py-2.5 text-right tabular-nums">₹{{ number_format((float) $line->line_total, 2) }}</td>
                    <td class="px-3 py-2.5 text-right tabular-nums">{{ $line->unit_cost !== null ? '₹'.number_format((float) $line->unit_cost, 4) : '—' }}</td>
                @endif
            </tr>
        @endforeach
    </x-sms.data-table-lite>

    <x-sms.reverse-modal noun="inward" effect="Books opposite ledger entries and keeps the original visible. Blocked if later movements exist for any item." />
</div>
