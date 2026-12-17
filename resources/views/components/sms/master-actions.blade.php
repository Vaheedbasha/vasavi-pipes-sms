@props(['row', 'approval' => false, 'align' => 'end', 'button' => false])

{{-- Row actions of a master record. Each is shown only when the model policy allows it for this user and record.
     A wrapping row; align="start" is used inside a cell on phones. --}}
<div @class(['flex flex-wrap items-center gap-1', 'justify-end' => $align === 'end', '-ml-1.5' => $align === 'start'])>
@can('update', $row)
    <x-sms.row-action :button="$button" wire:click="openEdit({{ $row->id }})">Edit</x-sms.row-action>
@endcan
@if ($approval)
    @can('submit', $row)
        <x-sms.row-action :button="$button" wire:click="askSubmit({{ $row->id }})">Submit for approval</x-sms.row-action>
    @endcan
    @can('approve', $row)
        <x-sms.row-action :button="$button" tone="success" wire:click="askApprove({{ $row->id }})">Approve</x-sms.row-action>
        <x-sms.row-action :button="$button" tone="danger" wire:click="openReject({{ $row->id }})">Reject</x-sms.row-action>
    @endcan
@endif
@can('toggleActive', $row)
    @if ($row->is_active)
        <x-sms.row-action :button="$button" tone="muted" wire:click="askToggle({{ $row->id }})">Deactivate</x-sms.row-action>
    @else
        <x-sms.row-action :button="$button" tone="success" wire:click="toggle({{ $row->id }})">Activate</x-sms.row-action>
    @endif
@endcan
</div>
