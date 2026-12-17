@props(['row'])

{{-- The only actions kept on a list row: the ones that wait on a person (submit a draft, approve or reject a pending record).
     Everything else is inside the record's pop-up. Shown only when the model policy allows it. --}}
@canany(['submit', 'approve'], $row)
    <div class="mt-1.5 flex flex-wrap items-center gap-1 -ml-1.5">
        @can('submit', $row)
            <x-sms.row-action wire:click="askSubmit({{ $row->id }})">Submit for approval</x-sms.row-action>
        @endcan
        @can('approve', $row)
            <x-sms.row-action tone="success" wire:click="askApprove({{ $row->id }})">Approve</x-sms.row-action>
            <x-sms.row-action tone="danger" wire:click="openReject({{ $row->id }})">Reject</x-sms.row-action>
        @endcan
    </div>
@endcanany
