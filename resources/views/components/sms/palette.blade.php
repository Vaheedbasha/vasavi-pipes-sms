{{-- Command palette (Ctrl K): jump to any page the signed-in user is allowed to open. State lives in the shell's Alpine scope. --}}
<div x-show="palette" x-cloak class="fixed inset-0 z-50 flex items-start justify-center px-3 pt-[12vh]" role="dialog" aria-modal="true" aria-label="Search and jump to a page">
    <div class="absolute inset-0 bg-black/50" x-on:click="palette = false"></div>

    <div class="relative w-full max-w-lg overflow-hidden rounded-xl border border-line bg-surface shadow-xl" x-on:keydown="key($event)">
        <div class="flex items-center gap-2 border-b border-line px-3">
            <x-icon name="magnifying-glass" class="size-4 shrink-0 text-muted" />
            <input x-ref="q" x-model="q" x-on:input="typed()" type="text" autocomplete="off" placeholder="Search items, suppliers, vouchers or pages"
                   class="h-12 flex-1 border-0 bg-transparent px-0 text-sm text-ink placeholder:text-muted focus:ring-0" aria-label="Search items, suppliers, vouchers and pages">
            <kbd class="rounded border border-line px-1.5 text-[11px] text-muted">Esc</kbd>
        </div>

        <p class="border-b border-line px-3 py-1.5 text-xs text-muted" x-show="q.trim().length >= 2 && ! searching && records.length" x-text="records.length + ' matching ' + (records.length === 1 ? 'record' : 'records')"></p>
        <ul class="max-h-[60vh] overflow-y-auto py-1" role="listbox">
            <template x-for="(item, i) in results" :key="item.group + item.url + item.label">
                <li role="option" x-bind:aria-selected="i === idx">
                    <button type="button" x-on:click="go(item)" x-on:mouseenter="idx = i"
                            class="flex w-full items-center justify-between gap-3 px-3 py-2 text-left text-sm"
                            x-bind:class="i === idx ? 'bg-primary-600/10 text-ink' : 'text-ink'">
                        <span class="min-w-0">
                            <span class="block truncate" x-text="item.label"></span>
                            <span class="block truncate text-xs text-muted" x-show="item.sub" x-text="item.sub"></span>
                        </span>
                        <span class="shrink-0 rounded-full border border-line bg-surface-2 px-2 py-0.5 text-[11px] text-muted" x-text="item.group"></span>
                    </button>
                </li>
            </template>
            <li x-show="results.length === 0 && ! searching" class="px-3 py-8 text-center text-sm text-muted">Nothing matches your search.</li>
            <li x-show="searching" class="px-3 py-2 text-center text-xs text-muted">Searching…</li>
        </ul>
    </div>
</div>
