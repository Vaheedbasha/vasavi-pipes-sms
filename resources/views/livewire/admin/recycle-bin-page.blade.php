<div>
    <x-sms.page-header title="Recycle Bin" description="Deleted draft vouchers are kept here for a while. Restore one as a draft, or remove it for good." />

    <x-sms.data-table
        :columns="[
            ['key' => 'voucher', 'label' => 'Voucher', 'sortable' => true],
            ['key' => 'type', 'label' => 'Type'],
            ['key' => 'lines', 'label' => 'Lines', 'align' => 'right'],
            ['key' => 'by', 'label' => 'Deleted by'],
            ['key' => 'deleted', 'label' => 'Deleted', 'sortable' => true],
            ['key' => 'actions', 'label' => 'Actions', 'align' => 'right'],
        ]"
        :rows="$rows" :sort-by="$sortBy" :sort-dir="$sortDir" :term="$search" :per-page="$perPage"
        placeholder="Search voucher number" empty-icon="trash" empty-title="The Recycle Bin is empty" empty-description="Draft vouchers you delete will appear here.">

        @foreach ($rows as $item)
            <tr wire:key="bin-{{ $item->id }}">
                <td class="whitespace-nowrap px-3 py-2.5 font-medium">{{ $item->label }}</td>
                <td class="whitespace-nowrap px-3 py-2.5 text-muted">{{ $item->typeLabel() }}</td>
                <td class="px-3 py-2.5 text-right tabular-nums">{{ count($item->payload['lines'] ?? []) }}</td>
                <td class="whitespace-nowrap px-3 py-2.5 text-muted">{{ $item->deleter?->name ?? '—' }}</td>
                <td class="whitespace-nowrap px-3 py-2.5 text-muted">{{ $item->deleted_at?->format('d M Y H:i') }}</td>
                <td class="whitespace-nowrap px-3 py-2.5 text-right">
                    <button type="button" wire:click="askRestore({{ $item->id }})" class="rounded px-1.5 py-1 text-xs font-medium text-success hover:bg-surface-2">Restore</button>
                    <button type="button" wire:click="askDestroy({{ $item->id }})" class="rounded px-1.5 py-1 text-xs font-medium text-danger hover:bg-surface-2">Delete permanently</button>
                </td>
            </tr>
        @endforeach
    </x-sms.data-table>
</div>
