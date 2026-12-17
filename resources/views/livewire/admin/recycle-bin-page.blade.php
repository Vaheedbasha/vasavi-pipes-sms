<div>
    <x-sms.page-header title="Recycle Bin" description="Deleted draft vouchers are kept here for a while. Restore one as a draft, or remove it for good." />

    <x-sms.data-table
        :columns="[
            ['key' => 'voucher', 'label' => 'Voucher', 'sortable' => true],
            ['key' => 'type', 'label' => 'Type'],
            ['key' => 'lines', 'label' => 'Lines', 'align' => 'right'],
            ['key' => 'by', 'label' => 'Deleted by'],
            ['key' => 'deleted', 'label' => 'Deleted', 'sortable' => true],
        ]"
        :rows="$rows" :sort-by="$sortBy" :sort-dir="$sortDir" :term="$search" :per-page="$perPage"
        placeholder="Search voucher number" empty-icon="trash" empty-title="The Recycle Bin is empty" empty-description="Draft vouchers you delete will appear here.">

        @foreach ($rows as $item)
            <x-sms.row wire:key="bin-{{ $item->id }}">
                <td class="whitespace-nowrap px-3 py-2.5"><button type="button" data-row-open wire:click="openView({{ $item->id }})" class="font-medium hover:text-primary-600 hover:underline">{{ $item->label }}</button></td>
                <td class="whitespace-nowrap px-3 py-2.5 text-muted">{{ $item->typeLabel() }}</td>
                <td class="px-3 py-2.5 text-right tabular-nums">{{ count($item->payload['lines'] ?? []) }}</td>
                <td class="whitespace-nowrap px-3 py-2.5 text-muted">{{ $item->deleter?->name ?? '—' }}</td>
                <td class="whitespace-nowrap px-3 py-2.5 text-muted">{{ $item->deleted_at?->format('d M Y H:i') }}</td>
            </x-sms.row>
        @endforeach
    </x-sms.data-table>

    @php
        $b = $this->viewing;
        $binLines = $b ? collect($b->payload['lines'] ?? []) : collect();
        $binItems = $binLines->isNotEmpty() ? \App\Models\Item::query()->whereIn('id', $binLines->pluck('item_id')->filter())->pluck('name', 'id') : collect();
    @endphp
    <x-modal wire="viewOpen" title="Deleted voucher" size="lg" scrollable>
        @if ($b)
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div class="min-w-0">
                    <h2 class="text-lg font-semibold leading-tight text-ink">{{ $b->label }}</h2>
                    <p class="mt-0.5 text-sm text-muted">{{ $b->typeLabel() }}</p>
                </div>
            </div>
            <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-2">
                <div><dt class="text-xs text-muted">Deleted by</dt><dd class="mt-0.5 text-ink">{{ $b->deleter?->name ?? '—' }}</dd></div>
                <div><dt class="text-xs text-muted">Deleted on</dt><dd class="mt-0.5 text-ink">{{ $b->deleted_at?->format('d M Y H:i') }}</dd></div>
            </dl>
            <ul class="mt-4 divide-y divide-line rounded-md border border-line text-sm">
                @forelse ($binLines as $line)
                    <li class="flex items-center justify-between gap-3 px-3 py-2">
                        <span class="min-w-0 truncate">{{ $binItems[$line['item_id'] ?? 0] ?? 'Item' }}</span>
                        <span class="shrink-0 tabular-nums text-muted">{{ number_format((float) ($line['quantity'] ?? 0), 2) }}</span>
                    </li>
                @empty
                    <li class="px-3 py-3 text-center text-muted">No lines were saved.</li>
                @endforelse
            </ul>
            <div class="mt-5 flex flex-wrap items-center gap-2 border-t border-line pt-4">
                <x-sms.row-action button tone="success" wire:click="askRestore({{ $b->id }})">Restore as draft</x-sms.row-action>
                <x-sms.row-action button tone="danger" wire:click="askDestroy({{ $b->id }})">Delete permanently</x-sms.row-action>
            </div>
        @endif
    </x-modal>
</div>
