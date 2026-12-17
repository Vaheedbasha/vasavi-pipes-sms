<div>
    @unless ($embedded)
        <x-sms.page-header :title="$voucherId ? 'Edit inward draft' : 'New inward'"
            :back="$voucherId ? route('sms.stock.inward.show', $voucherId) : route('sms.stock.inward')"
            :back-label="$voucherId ? 'Back to draft' : 'Inward'"
            description="Saving creates a draft only. Stock and average cost change when you post it from the next screen." />
    @endunless

    <form wire:submit="save" class="space-y-5" x-data="{{ $embedded ? '{}' : "smsGuard(['lines', 'supplier_id'])" }}">
        <x-sms.panel title="Supplier and invoice">
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <x-select.styled wire:model="supplier_id" label="Supplier *" searchable :options="$supplierOptions" select="label:label|value:value" placeholder="Choose a supplier" />
                </div>
                <x-input wire:model="invoice_number" label="Invoice number *" autocomplete="off" />
                <x-input wire:model="invoice_date" type="date" label="Invoice date *" />
                <x-input wire:model="transaction_date" type="date" label="Received on *" hint="May be backdated. The actual entry time is recorded automatically." />
                <x-input wire:model.blur="invoice_total" type="number" step="0.01" min="0" label="Invoice total (₹), only if the invoice shows one combined total"
                         hint="Leave blank if each item has its own amount. If you enter it, the item totals below must add up to it exactly." />
                <div class="sm:col-span-2"><x-textarea wire:model="notes" label="Notes" rows="2" /></div>
            </div>
        </x-sms.panel>

        <x-sms.panel title="Items">
            <div class="space-y-3">
                @foreach ($lines as $i => $line)
                    <div wire:key="line-{{ $i }}" class="grid gap-3 rounded-md border border-line p-3 sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)_auto] sm:items-start">
                        <div>
                            <x-select.styled wire:model.live="lines.{{ $i }}.item_id" label="Item *" searchable :options="$itemOptions" select="label:label|value:value" placeholder="Choose an item" />
                            @if (($line['item_id'] ?? '') !== '' && isset($uoms[$line['item_id']]))
                                <p class="mt-1 text-xs text-muted">Unit: {{ $uoms[$line['item_id']] }}</p>
                            @endif
                        </div>
                        <x-input wire:model.blur="lines.{{ $i }}.quantity" type="number" step="0.01" min="0" label="Quantity *" />
                        <x-input wire:model.blur="lines.{{ $i }}.line_total" type="number" step="0.01" min="0" label="Item total (₹) *" />
                        <div class="sm:pt-6">
                            <x-button icon="trash" color="red" outline sm wire:click="removeLine({{ $i }})" title="Remove this line" :disabled="count($lines) === 1" />
                        </div>
                    </div>
                @endforeach
                @error('lines') <p class="text-sm text-danger">{{ $message }}</p> @enderror
            </div>
            <div class="mt-3 flex flex-wrap items-center justify-between gap-2">
                <x-button text="Add item" icon="plus" color="secondary" outline sm wire:click="addLine" />
                <p class="text-sm text-muted">
                    Lines total: <span class="font-semibold tabular-nums text-ink">₹{{ number_format((float) $total, 2) }}</span>
                    @if ($difference !== null)
                        @if (bccomp($difference, '0', 2) === 0)
                            <span class="text-success">· matches the invoice total</span>
                        @else
                            <span class="text-danger">· differs from the invoice total by ₹{{ number_format((float) $difference, 2) }} (must be 0 to post)</span>
                        @endif
                    @endif
                </p>
            </div>
        </x-sms.panel>

        <div class="flex flex-wrap justify-end gap-2">
            @if ($embedded)
                @if ($voucherId)
                    <x-button text="Cancel" color="secondary" outline wire:click="$dispatch('modal-open', { modal: 'inward-show', id: {{ $voucherId }} })" />
                @else
                    <x-button text="Cancel" color="secondary" outline wire:click="$dispatch('modal-close')" />
                @endif
            @else
                <x-button text="Cancel" color="secondary" outline :href="$voucherId ? route('sms.stock.inward.show', $voucherId) : route('sms.stock.inward')" wire:navigate />
            @endif
            <x-button text="Save draft" type="submit" icon="check" loading="save" />
        </div>
    </form>
</div>
