<div data-record-popup>
    <x-modal wire="show" :title="$title" :size="$size" scrollable>
        @if ($show && $kind !== '')
            <div wire:key="record-{{ $nonce }}">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2 text-xs">
                    <span>
                        @if (count($trail))
                            <button type="button" wire:click="back" class="inline-flex items-center gap-1 font-medium text-primary-600 hover:underline"><x-icon name="arrow-left" class="size-3.5" /> Back</button>
                        @endif
                    </span>
                    @if ($full)
                        <a href="{{ $full }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1 font-medium text-primary-600 hover:underline">Open full page <x-icon name="arrow-top-right-on-square" class="size-3.5" /></a>
                    @endif
                </div>

                @switch($kind)
                    @case('item')
                        <livewire:stock.item-details-popup :item="$recordId" :key="'item-'.$nonce" />
                        @break
                    @case('supplier')
                        <livewire:masters.supplier-show :id="$recordId" :embedded="true" :key="'supplier-'.$nonce" />
                        @break
                    @case('inward-show')
                        <livewire:stock.inward-show :id="$recordId" :embedded="true" :key="'inward-show-'.$nonce" />
                        @break
                    @case('outward-show')
                        <livewire:stock.outward-show :id="$recordId" :embedded="true" :key="'outward-show-'.$nonce" />
                        @break
                @endswitch
            </div>
        @endif
    </x-modal>
</div>
