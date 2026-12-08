@php
    $money = fn ($v) => '₹'.number_format((float) $v, 2);
    $count = fn ($v) => number_format((float) $v);
    $queues = [
        'items' => ['label' => 'Items', 'route' => 'sms.masters.items'],
        'categories' => ['label' => 'Categories', 'route' => 'sms.masters.categories'],
        'suppliers' => ['label' => 'Suppliers', 'route' => 'sms.masters.suppliers'],
    ];
    $lowUrl = route('sms.masters.items', ['filters' => ['stock' => 'low']]);
    $linkClass = 'block rounded-lg focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-600';
@endphp

<div>
    <x-sms.page-header title="Dashboard" :description="now()->format('l, j F Y').' · '.($admin ? 'Stock, approvals and consumption at a glance.' : 'Stock and movement at a glance.')">
        <x-slot:actions>
            <x-button text="Download PDF" icon="document-arrow-down" color="secondary" outline x-on:click="$wire.exportPdf(window.smsCharts ? window.smsCharts.snapshots() : {})" wire:loading.attr="disabled" wire:target="exportPdf" title="Headline figures and both charts, with their data, as a PDF" />
            @if ($canOutward) <x-button text="New outward" icon="arrow-up-tray" :href="route('sms.stock.outward.create')" wire:navigate /> @endif
            @if ($canInward) <x-button text="New inward" icon="arrow-down-tray" :href="route('sms.stock.inward.create')" wire:navigate color="secondary" outline /> @endif
        </x-slot:actions>
    </x-sms.page-header>

    {{-- Headline figures --}}
    <div class="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        @if ($admin)
            <a href="{{ $stockReport }}" wire:navigate class="{{ $linkClass }}" aria-label="Stock value {{ $money($stockValue) }}. Open the Stock Analysis report.">
                <x-sms.kpi label="Stock value" :value="$money($stockValue)" hint="At weighted average cost · open report" class="h-full transition-colors hover:bg-surface-2" />
            </a>
        @else
            <a href="{{ route('sms.masters.items') }}" wire:navigate class="{{ $linkClass }}" aria-label="Active items {{ $count($itemCount) }}. Open the item list.">
                <x-sms.kpi label="Active items" :value="$count($itemCount)" hint="Approved and in use · view list" class="h-full transition-colors hover:bg-surface-2" />
            </a>
        @endif

        <a href="{{ $lowUrl }}" wire:navigate class="{{ $linkClass }}" aria-label="Items below minimum: {{ $lowCount }}. Open the list.">
            <x-sms.kpi label="Items below minimum" :value="$count($lowCount)" :hint="$lowCount > 0 ? 'Needs reordering · view list' : 'All items are above minimum'" :tone="$lowCount > 0 ? 'warning' : 'success'" class="h-full transition-colors hover:bg-surface-2" />
        </a>

        <a href="{{ $inwardReport }}" wire:navigate class="{{ $linkClass }}" aria-label="Inward in {{ $monthName }}. Open the Inward Analysis report for the month.">
            <x-sms.kpi :label="'Inward in '.$monthName" :value="$admin ? $money($flow['inward_total']) : $count($flow['inward_total']).' '.\Illuminate\Support\Str::plural('voucher', (int) $flow['inward_total'])" :hint="($admin ? 'Value of posted inward' : 'Posted inward vouchers').' · open report'" class="h-full transition-colors hover:bg-surface-2" />
        </a>
        <a href="{{ $outwardReport }}" wire:navigate class="{{ $linkClass }}" aria-label="Outward in {{ $monthName }}. Open the Consumption Analysis report for the month.">
            <x-sms.kpi :label="'Outward in '.$monthName" :value="$admin ? $money($flow['outward_total']) : $count($flow['outward_total']).' '.\Illuminate\Support\Str::plural('voucher', (int) $flow['outward_total'])" :hint="($admin ? 'Value issued to departments' : 'Posted outward vouchers').' · open report'" class="h-full transition-colors hover:bg-surface-2" />
        </a>
    </div>

    <div class="mb-4 grid gap-4 lg:grid-cols-3">
        {{-- This month: inward against outward --}}
        <x-sms.panel class="lg:col-span-2" :title="'Inward vs Outward, '.$monthName" :description="$admin ? 'Value by week of the month' : 'Vouchers by week of the month'">
            <x-slot:actions>
                <a href="{{ $inwardReport }}" wire:navigate class="text-xs font-medium text-primary-600 hover:underline">Inward report</a>
                <a href="{{ $outwardReport }}" wire:navigate class="ml-3 text-xs font-medium text-primary-600 hover:underline">Outward report</a>
            </x-slot:actions>
            <x-sms.chart type="bar" :labels="$flow['weeks']" :format="$admin ? 'currency' : 'integer'" height="" style="height:280px" :data-chart-title="'Inward vs Outward, '.$monthName"
                :datasets="[['label' => $admin ? 'Inward value' : 'Inward vouchers', 'data' => $flow['inward'], 'color' => 3], ['label' => $admin ? 'Outward value' : 'Outward vouchers', 'data' => $flow['outward'], 'color' => 2]]"
                :summary="'Inward against outward for each week of '.$monthName" />
        </x-sms.panel>

        @if ($admin)
            {{-- Pending approvals --}}
            <x-sms.panel title="Pending approvals" :description="$pendingTotal > 0 ? $pendingTotal.' waiting for an Admin' : 'Nothing is waiting'">
                <ul class="divide-y divide-line">
                    @foreach ($queues as $key => $q)
                        <li class="py-2.5 first:pt-0 last:pb-0">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-sm font-medium text-ink">{{ $q['label'] }}</span>
                                @if ($pending[$key] > 0)
                                    <a href="{{ route($q['route'], ['filters' => ['status' => $pendingStatus]]) }}" wire:navigate
                                       class="inline-flex items-center gap-1.5 rounded-md bg-warning/10 px-2 py-1 text-xs font-semibold text-warning hover:underline"
                                       aria-label="Review {{ $pending[$key] }} pending {{ strtolower($q['label']) }}">
                                        {{ $pending[$key] }} to review <x-icon name="chevron-right" class="size-3.5" />
                                    </a>
                                @else
                                    <span class="text-xs text-muted">None</span>
                                @endif
                            </div>
                            @foreach ($pendingNames[$key] as $rec)
                                <div class="mt-0.5 truncate text-xs text-muted">{{ $rec['name'] }}@if ($rec['by']) · by {{ $rec['by'] }}@endif</div>
                            @endforeach
                        </li>
                    @endforeach
                </ul>
            </x-sms.panel>
        @else
            {{-- Running low (quantities only) --}}
            <x-sms.panel title="Running low" :description="$lowCount > 0 ? 'Most urgent first' : 'Nothing is below its minimum'">
                @if ($lowStock->isNotEmpty())
                    <ul class="divide-y divide-line">
                        @foreach ($lowStock as $i)
                            @php $qty = (float) ($i->balance?->quantity ?? 0); @endphp
                            <li class="flex items-center justify-between gap-3 py-2 first:pt-0 last:pb-0">
                                <span class="min-w-0 truncate text-sm text-ink">{{ $i->code }} – {{ $i->name }}</span>
                                <span @class(['shrink-0 text-xs tabular-nums', 'font-semibold text-danger' => $qty <= 0, 'text-warning' => $qty > 0])>{{ number_format($qty, 2) }} / {{ number_format((float) $i->min_stock, 2) }} {{ $i->uom?->name }}</span>
                            </li>
                        @endforeach
                    </ul>
                    <a href="{{ $lowUrl }}" wire:navigate class="mt-3 inline-block text-xs font-medium text-primary-600 hover:underline">View all {{ $lowCount }}</a>
                @else
                    <p class="text-sm text-muted">Stock is healthy across all items with a minimum.</p>
                @endif

                @if ($mySubmissions->isNotEmpty())
                    <div class="mt-4 border-t border-line pt-3">
                        <h3 class="text-xs font-semibold uppercase tracking-wide text-muted">My submissions</h3>
                        <ul class="mt-1.5 space-y-1">
                            @foreach ($mySubmissions->take(4) as $s)
                                <li class="flex items-center justify-between gap-2 text-sm"><span class="truncate text-ink">{{ $s['type'] }}: {{ $s['name'] }}</span><span class="shrink-0 text-xs text-muted">{{ $s['status'] }}</span></li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </x-sms.panel>
        @endif
    </div>

    <div class="grid gap-4 lg:grid-cols-2">
        {{-- Consumption by department --}}
        <x-sms.panel title="Consumption by department" :description="$periodLabel.($admin ? ' · value issued' : ($uomName ? ' · quantity in '.$uomName : ' · quantity')).' · every department, click a bar to open its report'" class="{{ count($deptLabels) > 12 ? 'lg:col-span-2' : '' }}">
            <x-slot:actions>
                <div class="inline-flex rounded-md border border-line p-0.5 text-xs" role="group" aria-label="Period">
                    <button type="button" wire:click="$set('period', 'month')" aria-pressed="{{ $period === 'month' ? 'true' : 'false' }}" @class(['rounded px-2.5 py-1 font-medium', 'bg-primary-600 text-white' => $period === 'month', 'text-muted hover:text-ink' => $period !== 'month'])>This month</button>
                    <button type="button" wire:click="$set('period', 'fy')" aria-pressed="{{ $period === 'fy' ? 'true' : 'false' }}" @class(['rounded px-2.5 py-1 font-medium', 'bg-primary-600 text-white' => $period === 'fy', 'text-muted hover:text-ink' => $period !== 'fy'])>This year</button>
                </div>
                <a href="{{ $deptReport }}" wire:navigate class="ml-3 text-xs font-medium text-primary-600 hover:underline">Open report</a>
            </x-slot:actions>
            <div @class(['sms-scroll', 'max-h-[30rem] overflow-y-auto pr-1' => count($deptLabels) > 12])>
                <x-sms.chart type="bar" :labels="$deptLabels" :datasets="[['label' => $admin ? 'Consumption value' : 'Quantity', 'data' => $deptData, 'color' => 1]]" :links="$deptLinks"
                    :format="$admin ? 'currency' : 'number'" :horizontal="true" height="" :style="'height:'.max(220, 60 + count($deptLabels) * 34).'px'" :data-chart-title="'Consumption by department, '.$periodLabel"
                    :summary="'Consumption by department for '.$periodLabel" />
            </div>
        </x-sms.panel>

        {{-- Recent stock movements --}}
        <x-sms.panel flush title="Recent stock movements" description="The latest changes to stock">
            <x-slot:actions>
                <a href="{{ route('sms.stock.ledger') }}" wire:navigate class="text-xs font-medium text-primary-600 hover:underline">Open ledger</a>
            </x-slot:actions>
            <div class="sms-scroll overflow-x-auto">
                <table class="w-full min-w-[26rem] text-sm">
                    <thead class="border-b border-line bg-surface-2/60 text-xs uppercase tracking-wide text-muted">
                        <tr>
                            <th scope="col" class="whitespace-nowrap px-3 py-2 text-left font-medium">Date</th>
                            <th scope="col" class="px-3 py-2 text-left font-medium">Item</th>
                            <th scope="col" class="px-3 py-2 text-left font-medium">Type</th>
                            <th scope="col" class="px-3 py-2 text-right font-medium">Quantity</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line text-ink">
                        @forelse ($movements as $m)
                            @php $in = (float) $m->quantity_in; @endphp
                            <tr wire:key="mv-{{ $m->id }}">
                                <td class="whitespace-nowrap px-3 py-2.5 text-muted">{{ $m->transaction_date?->format('d M') }}</td>
                                <td class="px-3 py-2.5">
                                    <div class="max-w-[16rem] truncate">{{ $m->item?->name }}</div>
                                    <div class="font-mono text-xs text-muted">{{ $m->source?->code ?? '—' }}</div>
                                </td>
                                <td class="whitespace-nowrap px-3 py-2.5"><x-sms.status-badge :status="$m->movement_type->value" /></td>
                                <td @class(['whitespace-nowrap px-3 py-2.5 text-right font-medium tabular-nums', 'text-success' => $in > 0, 'text-warning' => $in <= 0])>{{ $in > 0 ? '+'.number_format($in, 2) : '−'.number_format((float) $m->quantity_out, 2) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-3 py-10 text-center text-muted">No stock movements yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-sms.panel>
    </div>
</div>
