@props(['noun' => 'record'])

{{-- Reject dialog shared by the approval masters; state lives in ManagesMasterRecords. --}}
<x-modal wire="rejectOpen" title="Reject {{ $noun }}" size="md">
    <form wire:submit="saveReject" id="reject-form" class="space-y-3">
        <p class="text-sm text-muted">The submitter sees this reason and can correct and resubmit.</p>
        <x-textarea wire:model="rejectReason" label="Rejection reason *" rows="3" />
    </form>
    <x-slot:footer>
        <x-button text="Cancel" color="secondary" outline wire:click="$set('rejectOpen', false)" />
        <x-button text="Reject" color="red" type="submit" form="reject-form" />
    </x-slot:footer>
</x-modal>
