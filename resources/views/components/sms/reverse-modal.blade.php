@props(['noun' => 'voucher', 'effect' => 'Books opposite ledger entries and keeps the original visible.'])

<x-modal wire="reverseOpen" title="Reverse this {{ $noun }}" size="md">
    <form wire:submit="saveReverse" id="reverse-form" class="space-y-3">
        <p class="text-sm text-muted">{{ $effect }} The reason is kept in the audit trail.</p>
        <x-textarea wire:model="reverseReason" label="Reason for reversal *" rows="3" />
    </form>
    <x-slot:footer>
        <x-button text="Cancel" color="secondary" outline wire:click="$set('reverseOpen', false)" />
        <x-button text="Reverse {{ $noun }}" color="red" type="submit" form="reverse-form" />
    </x-slot:footer>
</x-modal>
