@props([
    'columns',            // [['key' => 'name', 'label' => 'Name', 'sortable' => true, 'align' => 'left|right', 'class' => '']]
    'rows',               // paginator
    'compact' => false,   // true: no minimum width, for few-column tables that already fit a phone
    'sortBy' => '',
    'sortDir' => 'asc',
    'search' => true,
    'term' => '',         // the current search text (so chips and the empty state can react to it)
    'placeholder' => 'Search',
    'chips' => [],        // [['label' => 'Role: Admin', 'clear' => 'role']]
    'perPageOptions' => [10, 15, 25, 50, 100],
    'perPage' => 15,
    'emptyTitle' => 'Nothing here yet',
    'emptyDescription' => null,
    'emptyIcon' => 'inbox',
])

@php
    // On phones each row becomes a labelled card (see .sms-stack). Screens that already build their own phone layout
    // (compact tables, or columns hidden below md) are left alone.
    $stack = ! $compact && ! collect($columns)->contains(fn ($c) => str_contains($c['class'] ?? '', 'md:table-cell'));
    $stackClass = 'sms-stack-'.substr(md5(json_encode($columns)), 0, 8);
@endphp

{{-- The one list pattern: toolbar (search, filters, actions), active-filter chips, a table that scrolls inside its own
     container, and a footer with the count, page size and pages. Rows are supplied by the screen as the default slot. --}}
<x-sms.panel flush>
    <div class="flex flex-wrap items-center gap-2 border-b border-line px-3 py-3" x-data="{ filtersOpen: false }">
        @if ($search)
            <div class="relative min-w-0 grow sm:max-w-[13rem]">
                <x-icon name="magnifying-glass" class="pointer-events-none absolute left-2.5 top-1/2 size-4 -translate-y-1/2 text-muted" />
                <input type="search" wire:model.live.debounce.300ms="search" placeholder="{{ $placeholder }}" aria-label="{{ $placeholder }}"
                       class="h-9 w-full rounded-md border-line bg-canvas pl-8 pr-3 text-sm text-ink placeholder:text-muted focus:border-primary-600 focus:ring-primary-600">
            </div>
        @endif
        @isset($filters)
            <button type="button" x-on:click="filtersOpen = ! filtersOpen" x-bind:aria-expanded="filtersOpen" class="flex h-9 items-center gap-1.5 rounded-md border border-line px-3 text-sm text-ink hover:bg-surface-2 sm:hidden">
                <x-icon name="funnel" class="size-4" /> Filters @if (count($chips)) <span class="rounded-full bg-primary-700 px-1.5 text-xs text-white">{{ count($chips) }}</span> @endif
            </button>
            <div class="flex flex-wrap items-center gap-2 max-sm:hidden max-sm:w-full sm:contents" x-bind:class="{ 'max-sm:hidden': ! filtersOpen }">{{ $filters }}</div>
        @endisset
        @isset($actions)
            <div class="ml-auto flex items-center gap-2">{{ $actions }}</div>
        @endisset
    </div>

    @if (count($chips) || trim($term) !== '')
        <div class="flex flex-wrap items-center gap-2 border-b border-line bg-surface-2/50 px-3 py-2 text-xs">
            <span class="text-muted">Filtered by:</span>
            @if (trim($term) !== '')
                <span class="inline-flex items-center gap-1 rounded-full border border-line bg-surface px-2 py-0.5">Search “{{ $term }}”
                    <button type="button" wire:click="$set('search', '')" class="text-muted hover:text-ink" aria-label="Clear search"><x-icon name="x-mark" class="size-3" /></button></span>
            @endif
            @foreach ($chips as $chip)
                <span class="inline-flex items-center gap-1 rounded-full border border-line bg-surface px-2 py-0.5">{{ $chip['label'] }}
                    <button type="button" wire:click="clearFilter('{{ $chip['clear'] }}')" class="text-muted hover:text-ink" aria-label="Remove filter {{ $chip['label'] }}"><x-icon name="x-mark" class="size-3" /></button></span>
            @endforeach
            <button type="button" wire:click="clearFilters" class="text-primary-600 hover:underline">Clear all</button>
        </div>
    @endif

    <div class="sms-scroll overflow-x-auto" wire:loading.class="opacity-60" wire:target="search,filters,sort,perPage,gotoPage,previousPage,nextPage">
        @if ($stack)
            <style>
                @media (max-width: 639px) {
                    @foreach (array_values($columns) as $n => $col)
                        @if (trim((string) ($col['label'] ?? '')) !== '' && ($col['key'] ?? '') !== 'actions')
                            .{{ $stackClass }} tbody td:nth-child({{ $n + 1 }})::before { content: {!! json_encode((string) $col['label'], JSON_HEX_TAG | JSON_UNESCAPED_UNICODE) !!}; }
                        @endif
                    @endforeach
                }
            </style>
        @endif
        <table @class(['w-full text-sm', 'min-w-[40rem]' => ! $compact, 'sms-stack '.$stackClass => $stack])>
            <thead class="border-b border-line bg-surface-2/60 text-xs uppercase tracking-wide text-muted">
                <tr>
                    @foreach ($columns as $col)
                        @php $active = ($col['sortable'] ?? false) && $sortBy === $col['key']; @endphp
                        <th scope="col" @if ($active) aria-sort="{{ $sortDir === 'asc' ? 'ascending' : 'descending' }}" @endif
                            @class(['whitespace-nowrap px-2 py-2 font-medium sm:px-3', 'text-right' => ($col['align'] ?? 'left') === 'right', 'text-left' => ($col['align'] ?? 'left') !== 'right', $col['class'] ?? ''])>
                            @if ($col['sortable'] ?? false)
                                <button type="button" wire:click="sort('{{ $col['key'] }}')" class="-my-1 inline-flex items-center gap-1 py-1 uppercase tracking-wide hover:text-ink">
                                    {{ $col['label'] }}
                                    <x-icon :name="$active ? ($sortDir === 'asc' ? 'chevron-up' : 'chevron-down') : 'chevron-up-down'" @class(['size-3.5', 'text-primary-600' => $active, 'opacity-50' => ! $active]) />
                                </button>
                            @elseif (trim((string) ($col['label'] ?? '')) === '')
                                <span class="sr-only">Actions</span>
                            @else
                                {{ $col['label'] }}
                            @endif
                        </th>
                    @endforeach
                </tr>
            </thead>
            <tbody class="divide-y divide-line text-ink">
                {{ $slot }}
            </tbody>
        </table>

        @if ($rows->isEmpty())
            @if (count($chips) || trim($term) !== '')
                <x-sms.empty-state icon="funnel" title="No matches" description="Nothing fits the current search and filters.">
                    <x-button text="Clear filters" wire:click="clearFilters" color="secondary" outline sm />
                </x-sms.empty-state>
            @else
                <x-sms.empty-state :icon="$emptyIcon" :title="$emptyTitle" :description="$emptyDescription">{{ $empty ?? '' }}</x-sms.empty-state>
            @endif
        @endif
    </div>

    <div class="flex flex-wrap items-center justify-between gap-2 border-t border-line px-3 py-2 text-xs text-muted">
        <span>
            @if ($rows->total() > 0) Showing {{ $rows->firstItem() }}–{{ $rows->lastItem() }} of {{ $rows->total() }} @else 0 results @endif
        </span>
        <div class="flex items-center gap-3">
            <label class="flex items-center gap-1.5">Rows
                <select wire:model.live="perPage" class="h-8 rounded-md border-line bg-canvas py-0 pl-2 pr-7 text-xs text-ink focus:border-primary-600 focus:ring-primary-600">
                    @foreach ($perPageOptions as $n)
                        <option value="{{ $n }}">{{ $n }}</option>
                    @endforeach
                </select>
            </label>
            @if ($rows->hasPages())
                <div class="flex items-center gap-1">
                    <button type="button" wire:click="previousPage" @disabled($rows->onFirstPage()) class="flex size-8 items-center justify-center rounded-md border border-line hover:bg-surface-2 disabled:opacity-40" aria-label="Previous page"><x-icon name="chevron-left" class="size-4" /></button>
                    <span class="px-1 tabular-nums">Page {{ $rows->currentPage() }} of {{ $rows->lastPage() }}</span>
                    <button type="button" wire:click="nextPage" @disabled(! $rows->hasMorePages()) class="flex size-8 items-center justify-center rounded-md border border-line hover:bg-surface-2 disabled:opacity-40" aria-label="Next page"><x-icon name="chevron-right" class="size-4" /></button>
                </div>
            @endif
        </div>
    </div>
</x-sms.panel>
