@php
    $qty = fn ($v) => number_format((float) $v, 2);
    $money = fn ($v) => '₹'.number_format((float) $v, 2);
    $date = fn ($v) => \Carbon\Carbon::parse($v)->format('d M Y');
@endphp

<div>
    @if ($embedded)
        <div class="mb-4">
            <h2 class="text-lg font-semibold leading-tight text-ink">{{ $supplier->name }}</h2>
            <p class="mt-0.5 font-mono text-xs text-muted">{{ $supplier->code }}</p>
        </div>
    @else
        <x-sms.page-header :title="$supplier->name" :description="$supplier->code" :back="route('sms.masters.suppliers')" back-label="Suppliers" />
    @endif

    <x-sms.panel class="mb-4" title="Supplier details">
        <dl class="grid grid-cols-1 gap-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
            @foreach ([
                'Contact person' => $supplier->contact_person,
                'Phone' => $supplier->phone,
                'Email' => $supplier->email,
                'GSTIN' => $supplier->gstin,
                'Address' => $supplier->address,
            ] as $label => $value)
                <div>
                    <dt class="text-xs text-muted">{{ $label }}</dt>
                    <dd class="mt-0.5 break-words text-ink">{{ $value ?: '—' }}</dd>
                </div>
            @endforeach
            <div>
                <dt class="text-xs text-muted">Status</dt>
                <dd class="mt-0.5"><x-sms.master-status :row="$supplier" /></dd>
            </div>
        </dl>
    </x-sms.panel>

    <x-sms.panel flush class="mb-4" title="Items supplied">
        <ul class="divide-y divide-line">
            @forelse ($items as $i)
                <li class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 px-4 py-2.5 text-sm">
                    <a href="{{ route('sms.stock.item-details', ['item' => $i->id]) }}" @if ($embedded) wire:click.prevent="$dispatch('item-pick', { id: {{ $i->id }} })" @else wire:navigate @endif class="font-medium text-primary-600 hover:underline">{{ $i->code }} – {{ $i->name }}</a>
                    <span class="text-xs tabular-nums text-muted">{{ $qty($i->quantity) }} {{ $i->uom }} · last {{ $date($i->last_date) }}@if ($admin) · avg. rate {{ $money($i->rate) }}@endif</span>
                </li>
            @empty
                <li class="px-4 py-6 text-center text-sm text-muted">Nothing has been received from this supplier yet.</li>
            @endforelse
        </ul>
    </x-sms.panel>

    <x-sms.panel flush title="Inward vouchers">
        <ul class="divide-y divide-line">
            @forelse ($vouchers as $v)
                <li wire:key="v-{{ $v->id }}" class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 px-4 py-2.5 text-sm">
                    <span>
                        <a href="{{ route('sms.stock.inward.show', $v->id) }}" @if ($embedded) wire:click.prevent="$dispatch('modal-open', { modal: 'inward-show', id: {{ $v->id }}, push: true })" @else wire:navigate @endif class="font-mono text-primary-600 hover:underline">{{ $v->code }}</a>
                        <span class="ml-2 text-xs text-muted">Invoice {{ $v->invoice_number }}</span>
                    </span>
                    <span class="text-xs tabular-nums text-muted">{{ $date($v->transaction_date) }}@if ($admin) · {{ $money($v->value) }}@endif</span>
                </li>
            @empty
                <li class="px-4 py-6 text-center text-sm text-muted">No posted inward vouchers.</li>
            @endforelse
        </ul>
        @if ($vouchers->hasPages())
            @if ($embedded)
                <p class="border-t border-line px-4 py-2.5 text-xs text-muted">Showing the latest {{ $vouchers->perPage() }} of {{ $vouchers->total() }}. Open the full page to see them all.</p>
            @else
                <div class="border-t border-line px-4 py-3">{{ $vouchers->links() }}</div>
            @endif
        @endif
    </x-sms.panel>
</div>
