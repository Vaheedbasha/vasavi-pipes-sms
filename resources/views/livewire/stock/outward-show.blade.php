<div>
    <x-sms.voucher-header :voucher="$voucher" noun="Outward" :back="$embedded ? null : route('sms.stock.outward')" back-label="Outward">
        @can('update', $voucher)
            @if ($embedded)
                <x-button text="Edit" icon="pencil-square" color="secondary" outline wire:click="$dispatch('modal-open', { modal: 'outward-form', id: {{ $voucher->id }} })" />
            @else
                <x-button text="Edit" icon="pencil-square" color="secondary" outline :href="route('sms.stock.outward.edit', $voucher->id)" wire:navigate />
            @endif
        @endcan
        @can('delete', $voucher) <x-button text="Delete draft" icon="trash" color="red" outline wire:click="askDelete" /> @endcan
        @can('reverse', $voucher) <x-button text="Reverse" icon="arrow-uturn-left" color="red" outline wire:click="openReverse" /> @endcan
        @can('post', $voucher) <x-button text="Post to stock" icon="check-badge" color="green" wire:click="askPost" /> @endcan
    </x-sms.voucher-header>

    @if ($voucher->status === \App\Enums\VoucherStatus::Draft && $attachments->isEmpty())
        <div class="mb-5 flex items-start gap-2 rounded-lg border border-warning/50 bg-warning/10 p-3 text-sm text-ink" role="status">
            <x-icon name="exclamation-triangle" class="mt-0.5 size-4 shrink-0 text-warning" />
            <p>This draft has no attachment yet. Edit it to attach the voucher, which is mandatory before it can be posted.</p>
        </div>
    @endif

    <x-sms.panel title="Details" class="mb-5">
        <dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <x-sms.fact label="Department">{{ $voucher->department?->name }}<span class="block font-mono text-xs text-muted">{{ $voucher->department?->code }}</span></x-sms.fact>
            <x-sms.fact label="Issue date">{{ $voucher->transaction_date->format('d M Y') }}</x-sms.fact>
            <x-sms.fact label="Requested by">{{ $voucher->requested_by }}</x-sms.fact>
            <x-sms.fact label="Issued by">{{ $voucher->creator?->name }}</x-sms.fact>
            <x-sms.fact label="Entered at">{{ $voucher->created_at?->format('d M Y H:i') }}</x-sms.fact>
            <x-sms.fact label="Posted">@if ($voucher->posted_at) {{ $voucher->posted_at->format('d M Y H:i') }} by {{ $voucher->poster?->name }} @endif</x-sms.fact>
            <x-sms.fact label="Notes" class="sm:col-span-2">{{ $voucher->notes }}</x-sms.fact>
        </dl>
    </x-sms.panel>

    <x-sms.data-table-lite title="Items" class="mb-5" :columns="array_values(array_filter([
        ['label' => 'Item'], ['label' => 'Unit'], ['label' => 'Machine'], ['label' => 'Quantity', 'align' => 'right'],
        $admin ? ['label' => 'Unit cost', 'align' => 'right'] : null,
        $admin ? ['label' => 'Issue value', 'align' => 'right'] : null,
    ]))">
        @foreach ($lines as $line)
            <tr wire:key="l-{{ $line->id }}">
                <td class="px-3 py-2.5">@if ($line->item)<x-sms.item-link :id="$line->item->id" class="font-medium">{{ $line->item->name }}</x-sms.item-link>@endif<span class="block font-mono text-xs text-muted">{{ $line->item?->code }}</span></td>
                <td class="px-3 py-2.5 text-muted">{{ $line->uom?->name }}</td>
                <td class="px-3 py-2.5 text-muted">{{ $line->machine?->name ?? '—' }}</td>
                <td class="px-3 py-2.5 text-right tabular-nums">{{ number_format((float) $line->quantity, 2) }}</td>
                @if ($admin)
                    <td class="px-3 py-2.5 text-right tabular-nums">{{ $line->unit_cost !== null ? '₹'.number_format((float) $line->unit_cost, 4) : '—' }}</td>
                    <td class="px-3 py-2.5 text-right tabular-nums">{{ $line->issue_value !== null ? '₹'.number_format((float) $line->issue_value, 2) : '—' }}</td>
                @endif
            </tr>
        @endforeach
    </x-sms.data-table-lite>

    <x-sms.panel title="Attachments" flush>
        @forelse ($attachments as $a)
            <div wire:key="att-{{ $a->id }}" class="flex items-center justify-between gap-2 border-b border-line px-4 py-2.5 text-sm last:border-b-0">
                <a href="{{ route('outward-attachments.show', $a) }}" target="_blank" rel="noopener" class="min-w-0 truncate text-primary-600 hover:underline">{{ $a->original_name }}</a>
                <span class="shrink-0 text-xs text-muted">{{ $a->sizeLabel() }} · {{ $a->created_at?->format('d M Y H:i') }}</span>
            </div>
        @empty
            <x-sms.empty-state icon="paper-clip" title="No attachment yet" description="At least one attachment is needed before this voucher can be posted." />
        @endforelse
    </x-sms.panel>

    <x-sms.reverse-modal noun="outward" effect="Returns the issued quantities to stock at their original issue value and keeps the original voucher visible." />
</div>
