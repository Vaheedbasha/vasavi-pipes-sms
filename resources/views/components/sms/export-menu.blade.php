{{-- Export menu for a list screen that uses the ExportsRegister trait. Buttons call exportExcel/exportPdf on the component. --}}
<div x-data="{ open: false, side: 'left', toggle() { this.open = ! this.open; if (this.open) { const r = this.$el.getBoundingClientRect(); this.side = r.left + 256 > window.innerWidth - 8 ? 'right' : 'left'; } } }" x-on:keydown.escape.window="open = false" class="relative">
    <x-button text="Export" icon="arrow-down-tray" color="secondary" x-on:click="toggle()" x-bind:aria-expanded="open" aria-haspopup="menu" />
    <div x-show="open" x-cloak x-transition.opacity x-on:click.outside="open = false" role="menu" aria-label="Export options"
         x-bind:class="side === 'right' ? 'right-0' : 'left-0'" class="absolute z-30 mt-1 w-64 rounded-lg border border-line bg-surface p-1 text-sm shadow-lg">
        <button type="button" role="menuitem" wire:click="exportExcel('filtered')" x-on:click="open = false" class="block w-full rounded-md px-3 py-2 text-left hover:bg-surface-2">Excel — current filters</button>
        <button type="button" role="menuitem" wire:click="exportPdf('filtered')" x-on:click="open = false" class="block w-full rounded-md px-3 py-2 text-left hover:bg-surface-2">PDF — current filters</button>
        <div class="my-1 border-t border-line"></div>
        <button type="button" role="menuitem" wire:click="exportExcel('all')" x-on:click="open = false" class="block w-full rounded-md px-3 py-2 text-left hover:bg-surface-2">Excel — all records</button>
        <button type="button" role="menuitem" wire:click="exportPdf('all')" x-on:click="open = false" class="block w-full rounded-md px-3 py-2 text-left hover:bg-surface-2">PDF — all records</button>
    </div>
</div>
