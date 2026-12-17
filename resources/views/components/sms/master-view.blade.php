@props(['row', 'title', 'approval' => false, 'size' => 'lg'])

{{-- The pop-up a list row opens: the record's details (the slot, as <dt>/<dd> facts) and every action available to this user.
     `extra` adds screen-specific buttons, such as "Open Item Details". --}}
<x-modal wire="viewOpen" :title="$title" :size="$size" scrollable>
    @if ($row)
        <div class="flex flex-wrap items-start justify-between gap-2">
            <div class="min-w-0">
                <h2 class="text-lg font-semibold leading-tight text-ink">{{ $row->name }}</h2>
                @if ($row->code ?? null)
                    <p class="mt-0.5 font-mono text-xs text-muted">{{ $row->code }}</p>
                @endif
            </div>
            @if (isset($row->status))
                <x-sms.master-status :row="$row" />
            @else
                <x-sms.status-badge :status="$row->is_active ? 'active' : 'disabled'" />
            @endif
        </div>

        @if (($row->status ?? null) === \App\Enums\ApprovalStatus::Rejected && $row->rejection_reason)
            <p class="mt-3 rounded-md border border-danger/40 bg-danger/10 px-3 py-2 text-sm text-danger">Rejected: {{ $row->rejection_reason }}</p>
        @endif

        <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-2">{{ $slot }}</dl>

        <div class="mt-5 flex flex-wrap items-center gap-2 border-t border-line pt-4">
            <x-sms.master-actions :row="$row" :approval="$approval" align="none" button />
            {{ $extra ?? '' }}
        </div>
    @endif
</x-modal>
