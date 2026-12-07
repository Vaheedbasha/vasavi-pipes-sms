@props(['row'])

{{-- One status for a master record: its approval state until approved, then whether it is in use. --}}
@php
    $approved = ($row->status instanceof \BackedEnum ? $row->status->value : (string) $row->status) === 'approved';
    $status = $approved ? ($row->is_active ? 'active' : 'disabled') : $row->status;
@endphp
<x-sms.status-badge :status="$status" />
