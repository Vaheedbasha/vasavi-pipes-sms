<div>
    <x-sms.page-header title="Cost Centre Consumption" description="What each department and machine has consumed: the value of posted Outward vouchers. Opening Stock and Inward are not consumption." />

    {{-- Filters --}}
    <x-sms.panel class="mb-4">
        <div class="flex flex-wrap items-end gap-x-4 gap-y-3">
            <x-sms.filter-select label="View by" wire:model.live="group">
                @foreach ($groups as $key => $label) <option value="{{ $key }}">{{ $label }}</option> @endforeach
            </x-sms.filter-select>
            <x-sms.date-filter label="From" wire:model.live="from" />
            <x-sms.date-filter label="To" wire:model.live="to" />
            <x-sms.filter-select label="Department" wire:model.live="department" class="max-w-[11rem]">
                <option value="">All departments</option>
                @foreach ($departments as $d) <option value="{{ $d->id }}">{{ $d->name }}</option> @endforeach
            </x-sms.filter-select>
            <x-sms.filter-select label="Machine" wire:model.live="machine" class="max-w-[11rem]">
                <option value="">All machines</option>
                <option value="none">{{ $notSpecified }}</option>
                @foreach ($machines as $m) <option value="{{ $m->id }}">{{ $m->name }}</option> @endforeach
            </x-sms.filter-select>
            <x-sms.filter-select label="Category" wire:model.live="category" class="max-w-[11rem]">
                <option value="">All categories</option>
                @foreach ($categories as $c) <option value="{{ $c->id }}">{{ $c->name }}</option> @endforeach
            </x-sms.filter-select>
            <x-sms.filter-select label="Item" wire:model.live="item" class="max-w-[14rem]">
                <option value="">All items</option>
                @foreach ($items as $i) <option value="{{ $i->id }}">{{ $i->code }} – {{ $i->name }}</option> @endforeach
            </x-sms.filter-select>
            <button type="button" wire:click="resetFilters" class="h-9 rounded-md px-2 text-sm font-medium text-primary-600 hover:underline">Reset</button>
        </div>
    </x-sms.panel>

    {{-- Headline figures --}}
    <div class="mb-4 grid gap-3 sm:grid-cols-3">
        <x-sms.kpi label="Consumed (Outward value)" :value="'₹'.number_format((float) $totals['outward_value'], 2)" hint="In the selected period and filters" />
        <x-sms.kpi label="Groups shown" :value="number_format($groupCount)" :hint="'Viewed by '.strtolower($groups[$group])" />
        <x-sms.kpi label="Largest group" :value="$largest['label'] ?? '—'" :hint="$largest ? '₹'.number_format((float) $largest['outward_value'], 2) : null" class="min-w-0 [&_.tnum]:truncate [&_.tnum]:text-lg" />
    </div>

    {{-- Charts --}}
    <div class="mb-4 grid gap-4 lg:grid-cols-3">
        <x-sms.panel class="lg:col-span-2" :title="$group === 'month' ? 'Consumption by month' : 'Top 10 by consumption value'">
            <x-sms.chart type="bar" :labels="$barLabels" :datasets="[['label' => 'Outward value', 'data' => $barData]]"
                         format="currency" :horizontal="$group !== 'month'" height="h-72"
                         summary="Consumption value by {{ strtolower($groups[$group]) }}" />
        </x-sms.panel>
        <x-sms.panel title="Share of consumption">
            <x-sms.chart type="doughnut" :labels="$shareLabels" :datasets="[['label' => 'Outward value', 'data' => $shareData]]"
                         format="currency" height="h-72" summary="Share of consumption value by {{ strtolower($groups[$group]) }}" />
        </x-sms.panel>
    </div>

    {{-- Detail table --}}
    <x-sms.panel flush title="Detail">
        <div class="sms-scroll overflow-x-auto" wire:loading.class="opacity-60">
            <table class="w-full min-w-[32rem] text-sm">
                <thead class="border-b border-line bg-surface-2/60 text-xs uppercase tracking-wide text-muted">
                    <tr>
                        @if ($group === 'department_machine')
                            <th scope="col" class="px-3 py-2 text-left font-medium">Department</th>
                            <th scope="col" class="px-3 py-2 text-left font-medium">Machine</th>
                        @else
                            <th scope="col" class="px-3 py-2 text-left font-medium">{{ $groups[$group] }}</th>
                        @endif
                        <th scope="col" class="px-3 py-2 text-right font-medium">Qty issued</th>
                        <th scope="col" class="px-3 py-2 text-right font-medium">Consumption value</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line text-ink">
                    @forelse ($rows as $row)
                        <tr wire:key="cc-{{ $loop->index }}-{{ $rows->currentPage() }}">
                            @if ($group === 'department_machine')
                                <td class="px-3 py-2.5">{{ $row['department'] }}</td>
                                <td class="px-3 py-2.5">{{ $row['machine'] }}</td>
                            @else
                                <td class="px-3 py-2.5">{{ $row['label'] }}</td>
                            @endif
                            <td class="px-3 py-2.5 text-right tabular-nums">{{ number_format((float) $row['outward_qty'], 2) }}</td>
                            <td class="px-3 py-2.5 text-right font-medium tabular-nums">₹{{ number_format((float) $row['outward_value'], 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-3 py-10 text-center text-muted">No consumption in the selected period and filters.</td></tr>
                    @endforelse
                </tbody>
                @if ($groupCount > 0)
                    <tfoot class="border-t border-line bg-surface-2/60 font-medium text-ink">
                        <tr>
                            <td class="px-3 py-2.5" @if ($group === 'department_machine') colspan="2" @endif>Total</td>
                            <td class="px-3 py-2.5"></td>
                            <td class="px-3 py-2.5 text-right tabular-nums">₹{{ number_format((float) $totals['outward_value'], 2) }}</td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-2 border-t border-line px-3 py-2 text-xs text-muted">
            <span>@if ($rows->total() > 0) Showing {{ $rows->firstItem() }}–{{ $rows->lastItem() }} of {{ $rows->total() }} @else 0 results @endif · Lines without a machine appear as “{{ $notSpecified }}”.</span>
            @if ($rows->hasPages())
                <div class="flex items-center gap-1">
                    <button type="button" wire:click="previousPage" @disabled($rows->onFirstPage()) class="flex size-8 items-center justify-center rounded-md border border-line hover:bg-surface-2 disabled:opacity-40" aria-label="Previous page"><x-icon name="chevron-left" class="size-4" /></button>
                    <span class="px-1 tabular-nums">Page {{ $rows->currentPage() }} of {{ $rows->lastPage() }}</span>
                    <button type="button" wire:click="nextPage" @disabled(! $rows->hasMorePages()) class="flex size-8 items-center justify-center rounded-md border border-line hover:bg-surface-2 disabled:opacity-40" aria-label="Next page"><x-icon name="chevron-right" class="size-4" /></button>
                </div>
            @endif
        </div>
    </x-sms.panel>
</div>
