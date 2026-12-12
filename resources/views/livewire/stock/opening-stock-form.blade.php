<div>
    <x-sms.page-header :title="$voucherId ? 'Edit opening stock draft' : 'New opening stock'"
        :back="$voucherId ? route('sms.stock.opening.show', $voucherId) : route('sms.stock.opening')"
        :back-label="$voucherId ? 'Back to draft' : 'Opening Stock'"
        description="Saving creates a draft only. Stock changes when you post it from the next screen." />

    <form wire:submit="save" class="space-y-5" x-data="smsGuard(['lines'])">
        <x-sms.panel title="Voucher">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-input wire:model="transaction_date" type="date" label="Date *" hint="May be backdated. The actual entry time is recorded automatically." />
                <x-textarea wire:model="notes" label="Notes" rows="2" />
            </div>
        </x-sms.panel>

        <x-sms.panel title="Items" description="One line per item. An item that already has stock cannot be given an opening balance.">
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
                        <x-input wire:model.blur="lines.{{ $i }}.total_value" type="number" step="0.01" min="0" label="Total opening value (₹) *" />
                        <div class="sm:pt-6">
                            <x-button icon="trash" color="red" outline sm wire:click="removeLine({{ $i }})" title="Remove this line" :disabled="count($lines) === 1" />
                        </div>
                    </div>
                @endforeach
                @error('lines') <p class="text-sm text-danger">{{ $message }}</p> @enderror
            </div>
            <div class="mt-3 flex flex-wrap items-center justify-between gap-2">
                <x-button text="Add item" icon="plus" color="secondary" outline sm wire:click="addLine" />
                <p class="text-sm text-muted">Lines total: <span class="font-semibold tabular-nums text-ink">₹{{ number_format((float) $total, 2) }}</span></p>
            </div>
        </x-sms.panel>

        <div class="flex flex-wrap justify-end gap-2">
            <x-button text="Cancel" color="secondary" outline :href="$voucherId ? route('sms.stock.opening.show', $voucherId) : route('sms.stock.opening')" wire:navigate />
            <x-button text="Save draft" type="submit" icon="check" loading="save" />
        </div>
    </form>
</div>
