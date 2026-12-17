@php
    $opt = fn ($rows, callable $label, array $extra = []) => array_merge($extra, $rows->map(fn ($r) => ['label' => $label($r), 'value' => (string) $r->id])->values()->all());
    $show = fn (string $k) => in_array($k, $keys, true);
    $cell = function ($value, string $type) {
        if ($value === null || $value === '') {
            return '—';
        }

        return match ($type) {
            'money' => '₹'.number_format((float) $value, 2),
            'qty' => number_format((float) $value, 2),
            'percent' => sprintf('%s%.1f%%', (float) $value >= 0 ? '+' : '', (float) $value),
            'date' => \Illuminate\Support\Carbon::parse($value)->format('d M Y'),
            'datetime' => \Illuminate\Support\Carbon::parse($value)->format('d M Y H:i'),
            default => (string) $value,
        };
    };
    $right = ['money', 'qty', 'percent'];
    $pies = collect($charts)->filter(fn ($c) => in_array($c['type'], ['pie', 'doughnut'], true))->count();
    $kpiCols = match (true) { count($kpis) >= 4 => 'lg:grid-cols-4', count($kpis) === 3 => 'lg:grid-cols-3', default => 'lg:grid-cols-2' };
@endphp

<div>
    <x-sms.page-header :title="$report->title()" :description="$report->description()">
        <x-slot:actions>
            <div x-data="{ open: false }" x-on:keydown.escape.window="open = false" class="relative">
                <x-button text="Export" icon="arrow-down-tray" x-on:click="open = ! open" x-bind:aria-expanded="open" aria-haspopup="menu" />
                <div x-show="open" x-cloak x-transition.opacity x-on:click.outside="open = false" role="menu" aria-label="Export options"
                     class="absolute right-0 z-30 mt-1 w-72 rounded-lg border border-line bg-surface p-1 text-sm shadow-lg">
                    <button type="button" role="menuitem" wire:click="exportExcel('filtered')" x-on:click="open = false" class="block w-full rounded-md px-3 py-2 text-left hover:bg-surface-2">Excel with charts — filtered view</button>
                    <button type="button" role="menuitem" x-on:click="open = false; $wire.exportPdf(window.smsCharts ? window.smsCharts.snapshots() : {}, 'filtered')" class="block w-full rounded-md px-3 py-2 text-left hover:bg-surface-2">PDF with charts — filtered view</button>
                    <div class="my-1 border-t border-line"></div>
                    <button type="button" role="menuitem" wire:click="exportExcel('all')" x-on:click="open = false" class="block w-full rounded-md px-3 py-2 text-left hover:bg-surface-2">Excel — all periods, no filters</button>
                    <button type="button" role="menuitem" x-on:click="open = false; $wire.exportPdf({}, 'all')" class="block w-full rounded-md px-3 py-2 text-left hover:bg-surface-2">PDF — all periods, no filters (tables)</button>
                </div>
            </div>
        </x-slot:actions>
    </x-sms.page-header>

    {{-- Filters --}}
    <x-sms.panel class="mb-3">
        <div x-data="{ filtersOpen: false }">
        <button type="button" x-on:click="filtersOpen = ! filtersOpen" x-bind:aria-expanded="filtersOpen" class="flex h-9 items-center gap-1.5 rounded-md border border-line px-3 text-sm text-ink hover:bg-surface-2 sm:hidden">
            <x-icon name="funnel" class="size-4" /> Filters
        </button>
        <div class="flex flex-wrap items-end gap-x-4 gap-y-3 max-sm:hidden max-sm:pt-3" x-bind:class="{ 'max-sm:hidden': ! filtersOpen }">
            @if ($show('fy'))
                <x-sms.filter-select label="Financial year" wire:model.live="filters.fy">
                    <option value="all">All time</option>
                    @foreach ($financialYears as $year => $label) <option value="{{ $year }}">{{ $label }}</option> @endforeach
                </x-sms.filter-select>
            @endif
            @if ($show('from')) <x-sms.date-filter label="From" wire:model.live="filters.from" /> @endif
            @if ($show('to')) <x-sms.date-filter label="To" wire:model.live="filters.to" /> @endif
            @if ($show('department'))
                <div class="w-52 max-w-full"><x-select.styled wire:model.live="filters.department" label="Department" searchable :options="$opt($departments, fn ($r) => $r->name)" select="label:label|value:value" placeholder="All departments" /></div>
            @endif
            @if ($show('machine'))
                <div class="w-52 max-w-full"><x-select.styled wire:model.live="filters.machine" label="Machine" searchable :options="$opt($machines, fn ($r) => $r->name, [['label' => \App\Services\Analytics\ConsumptionAnalytics::NOT_SPECIFIED, 'value' => 'none']])" select="label:label|value:value" placeholder="All machines" /></div>
            @endif
            @if ($show('supplier'))
                <div class="w-52 max-w-full"><x-select.styled wire:model.live="filters.supplier" label="Supplier" searchable :options="$opt($suppliers, fn ($r) => $r->name)" select="label:label|value:value" placeholder="All suppliers" /></div>
            @endif
            @if ($show('category'))
                <div class="w-52 max-w-full"><x-select.styled wire:model.live="filters.category" label="Category" searchable :options="$opt($categories, fn ($r) => $r->name)" select="label:label|value:value" placeholder="All categories" /></div>
            @endif
            @if ($show('item'))
                <div class="w-64 max-w-full"><x-select.styled wire:model.live="filters.item" label="Item" searchable :options="$opt($items, fn ($r) => $r->code.' – '.$r->name)" select="label:label|value:value" placeholder="Search by name or code" /></div>
            @endif
            @if ($show('uom') && ! $admin)
                <x-sms.filter-select label="UOM for quantity charts" wire:model.live="filters.uom" class="max-w-[9rem]">
                    <option value="">Most active</option>
                    @foreach ($uoms as $u) <option value="{{ $u->id }}">{{ $u->name }}</option> @endforeach
                </x-sms.filter-select>
            @endif
            <button type="button" wire:click="resetFilters" class="h-9 rounded-md px-2 text-sm font-medium text-primary-600 hover:underline">Reset</button>
        </div>

        @if ($show('compare') && $admin)
            <fieldset class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2 border-t border-line pt-3">
                <legend class="sr-only">Compare financial years</legend>
                <span class="text-xs font-medium text-muted">Compare financial years</span>
                @foreach ($financialYears as $year => $label)
                    <label class="flex items-center gap-1.5 text-sm text-ink">
                        <input type="checkbox" value="{{ $year }}" wire:model.live="filters.compare" class="size-4 rounded border-line text-primary-600 focus:ring-primary-600">
                        {{ $label }}
                    </label>
                @endforeach
            </fieldset>
        @endif
        </div>
    </x-sms.panel>

    <p class="mb-4 text-xs text-muted">Showing: {{ $context }}</p>

    {{-- Headline figures --}}
    @if (count($kpis))
        <div class="mb-4 grid gap-3 sm:grid-cols-2 {{ $kpiCols }}">
            @foreach ($kpis as $k)
                <x-sms.kpi wire:key="kpi-{{ $loop->index }}" :label="$k['label']" :value="$k['value']" :hint="$k['note']" :tone="$k['tone'] ?? null" />
            @endforeach
        </div>
    @endif

    {{-- Supporting table --}}
    <x-sms.panel flush :title="$tableTitle" description="Every row behind the charts, with the same filters.">
        <x-slot:actions>
            <label class="relative">
                <span class="sr-only">Search the table</span>
                <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search" class="h-9 w-44 rounded-md border-line bg-canvas py-0 text-sm text-ink focus:border-primary-600 focus:ring-primary-600">
            </label>
        </x-slot:actions>
        <div class="sms-scroll overflow-x-auto" wire:loading.class="opacity-60" wire:target="search,sort,perPage,filters,gotoPage,previousPage,nextPage">
            <table class="w-full min-w-[32rem] text-sm">
                <thead class="border-b border-line bg-surface-2/60 text-xs uppercase tracking-wide text-muted">
                    <tr>
                        @foreach ($columns as $col)
                            @php $isRight = in_array($col['type'], $right, true); @endphp
                            <th scope="col" @class(['whitespace-nowrap px-3 py-2 font-medium', 'text-right' => $isRight, 'text-left' => ! $isRight]) aria-sort="{{ $sortKey === $col['key'] ? ($sortDir === 'asc' ? 'ascending' : 'descending') : 'none' }}">
                                @if ($col['sortable'])
                                    <button type="button" wire:click="sort('{{ $col['key'] }}')" class="-my-1 inline-flex items-center gap-1 py-1 uppercase tracking-wide hover:text-ink">
                                        {{ $col['label'] }}
                                        @if ($sortKey === $col['key']) <span aria-hidden="true">{{ $sortDir === 'asc' ? '▲' : '▼' }}</span> @endif
                                    </button>
                                @else
                                    {{ $col['label'] }}
                                @endif
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-line text-ink">
                    @forelse ($table as $row)
                        <tr wire:key="row-{{ $table->currentPage() }}-{{ $loop->index }}">
                            @foreach ($columns as $col)
                                @php $v = $row[$col['key']] ?? null; @endphp
                                <td @class([
                                    'px-3 py-2.5',
                                    'whitespace-nowrap text-right tabular-nums' => in_array($col['type'], $right, true),
                                    'text-warning' => $col['type'] === 'percent' && $v !== null && (float) $v > 0,
                                    'text-success' => $col['type'] === 'percent' && $v !== null && (float) $v < 0,
                                ])>
                                    @if (isset($links[$col['key']]) && ($row['_link_'.$col['key']] ?? null))
                                        <button type="button" wire:click="$dispatch('modal-open', { modal: '{{ $links[$col['key']] }}', id: {{ (int) $row['_link_'.$col['key']] }} })" class="text-left font-medium text-primary-600 hover:underline">{{ $cell($v, $col['type']) }}</button>
                                    @else
                                        {{ $cell($v, $col['type']) }}
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @empty
                        <tr><td colspan="{{ count($columns) }}" class="px-3 py-10 text-center text-muted">No records for this selection.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-2 border-t border-line px-3 py-2 text-xs text-muted">
            <span>@if ($table->total() > 0) Showing {{ $table->firstItem() }}–{{ $table->lastItem() }} of {{ $table->total() }} @else 0 results @endif</span>
            <div class="flex items-center gap-3">
                <label class="flex items-center gap-1.5">Rows
                    <select wire:model.live="perPage" class="h-8 rounded-md border-line bg-canvas py-0 pl-2 pr-7 text-xs text-ink focus:border-primary-600 focus:ring-primary-600">
                        @foreach ([10, 25, 50] as $n) <option value="{{ $n }}">{{ $n }}</option> @endforeach
                    </select>
                </label>
                @if ($table->hasPages())
                    <div class="flex items-center gap-1">
                        <button type="button" wire:click="previousPage" @disabled($table->onFirstPage()) class="flex size-8 items-center justify-center rounded-md border border-line hover:bg-surface-2 disabled:opacity-40" aria-label="Previous page"><x-icon name="chevron-left" class="size-4" /></button>
                        <span class="px-1 tabular-nums">Page {{ $table->currentPage() }} of {{ $table->lastPage() }}</span>
                        <button type="button" wire:click="nextPage" @disabled(! $table->hasMorePages()) class="flex size-8 items-center justify-center rounded-md border border-line hover:bg-surface-2 disabled:opacity-40" aria-label="Next page"><x-icon name="chevron-right" class="size-4" /></button>
                    </div>
                @endif
            </div>
        </div>
    </x-sms.panel>
    {{-- Charts --}}
    @if (count($charts))
        <div class="mb-4 grid gap-4 lg:grid-cols-2">
            @foreach ($charts as $c)
                @php
                    $isPie = in_array($c['type'], ['pie', 'doughnut'], true);
                    $height = match (true) {
                        (bool) $c['horizontal'] => max(280, 70 + count($c['labels']) * 32),
                        $isPie => 340,
                        default => 320,
                    };
                    $wide = ! $isPie || $pies === 1 || count($c['labels']) > 12;
                    if ($isPie && count($c['labels']) > 8) {
                        $height = 340 + (int) ceil((count($c['labels']) - 8) / 3) * 24;
                    }
                    $tall = $c['horizontal'] && $height > 560;
                @endphp
                <x-sms.panel wire:key="chart-{{ $c['key'] }}" :title="$c['title']" :description="$c['description']" class="{{ $wide ? 'lg:col-span-2' : '' }}">
                    <p class="-mt-1 mb-2 flex flex-wrap gap-1.5 text-[11px]" aria-label="What this chart covers">
                        @foreach (explode(' · ', $c['scope']) as $chip)
                            <span class="rounded-full border border-line bg-surface-2 px-2 py-0.5 text-muted">{{ $chip }}</span>
                        @endforeach
                        <span class="rounded-full border border-line bg-surface-2 px-2 py-0.5 text-muted">All {{ count($c['labels']) }} shown</span>
                    </p>
                    {{-- A long list keeps the page short: the chart scrolls inside its panel, and the PDF/Excel export holds every row. --}}
                    <div @class(['sms-scroll', 'max-h-[34rem] overflow-y-auto pr-1' => $tall]) @if ($tall) tabindex="0" role="region" aria-label="{{ $c['title'] }} (scrollable)" @endif>
                        <x-sms.chart :type="$c['type']" :labels="$c['labels']" :datasets="$c['datasets']" :format="$c['format']" :horizontal="$c['horizontal']" :links="$c['links']"
                                     :colors="$c['colors']" height="" class="{{ $isPie ? 'mx-auto max-w-xl' : '' }}" :style="'height:'.$height.'px'" :data-chart-title="$c['title']" :summary="$c['title'].'. '.$c['description']" />
                    </div>
                </x-sms.panel>
            @endforeach
        </div>
    @else
        <x-sms.panel class="mb-4">
            <x-sms.empty-state icon="chart-bar" title="No data for these filters" description="Widen the period or clear a filter to see charts." />
        </x-sms.panel>
    @endif


    <livewire:record-popup />
</div>
