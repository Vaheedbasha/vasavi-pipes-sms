{{-- Command palette (Ctrl K): jump to any page the signed-in user is allowed to open. State lives in the shell's Alpine scope. --}}
<div x-show="palette" x-cloak class="fixed inset-0 z-50 flex items-start justify-center px-3 pt-[12vh]" role="dialog" aria-modal="true" aria-label="Search and jump to a page">
    <div class="absolute inset-0 bg-black/50" x-on:click="palette = false"></div>

    <div class="relative w-full max-w-lg overflow-hidden rounded-xl border border-line bg-surface shadow-xl" x-on:keydown="key($event)">
        <div class="flex items-center gap-2 border-b border-line px-3">
            <x-icon name="magnifying-glass" class="size-4 shrink-0 text-muted" />
            <input x-ref="q" x-model="q" x-on:input="idx = 0" type="text" autocomplete="off" placeholder="Jump to a page"
                   class="h-12 flex-1 border-0 bg-transparent px-0 text-sm text-ink placeholder:text-muted focus:ring-0" aria-label="Search pages">
            <kbd class="rounded border border-line px-1.5 text-[11px] text-muted">Esc</kbd>
        </div>

        <ul class="max-h-80 overflow-y-auto py-1" role="listbox">
            <template x-for="(item, i) in results" :key="item.url">
                <li role="option" x-bind:aria-selected="i === idx">
                    <button type="button" x-on:click="go(item)" x-on:mouseenter="idx = i"
                            class="flex w-full items-center justify-between gap-3 px-3 py-2 text-left text-sm"
                            x-bind:class="i === idx ? 'bg-primary-600/10 text-ink' : 'text-ink'">
                        <span x-text="item.label"></span>
                        <span class="text-xs text-muted" x-text="item.group"></span>
                    </button>
                </li>
            </template>
            <li x-show="results.length === 0" class="px-3 py-8 text-center text-sm text-muted">No pages match your search.</li>
        </ul>
    </div>
</div>
