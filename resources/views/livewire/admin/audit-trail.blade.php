<div>
    <x-sms.page-header title="Audit Trail" description="A permanent record of sign-ins, postings, approvals, reversals and administration. Entries cannot be edited or deleted." />

    <x-sms.data-table
        :columns="[
            ['key' => 'when', 'label' => 'When', 'sortable' => true],
            ['key' => 'user', 'label' => 'User', 'sortable' => true],
            ['key' => 'action', 'label' => 'Action', 'sortable' => true],
            ['key' => 'record', 'label' => 'Record'],
            ['key' => 'details', 'label' => '', 'align' => 'right'],
        ]"
        :rows="$rows" :sort-by="$sortBy" :sort-dir="$sortDir" :term="$search" :chips="$chips" :per-page="$perPage"
        :per-page-options="[25, 50, 100]" placeholder="Search action, user or record" empty-icon="clock" empty-title="No activity recorded yet">

        <x-slot:filters>
            <select wire:model.live="filters.action" aria-label="Filter by action" class="h-9 max-w-[11rem] rounded-md border-line bg-canvas py-0 pl-3 pr-8 text-sm text-ink focus:border-primary-600 focus:ring-primary-600">
                <option value="">All actions</option>
                @foreach ($actions as $a) <option value="{{ $a }}">{{ $a }}</option> @endforeach
            </select>
            <select wire:model.live="filters.actor" aria-label="Filter by user" class="h-9 max-w-[11rem] rounded-md border-line bg-canvas py-0 pl-3 pr-8 text-sm text-ink focus:border-primary-600 focus:ring-primary-600">
                <option value="">All users</option>
                @foreach ($actors as $id => $label) <option value="{{ $id }}">{{ $label }}</option> @endforeach
            </select>
            <label class="flex items-center gap-1.5 text-xs text-muted">From
                <input type="date" wire:model.live="filters.from" class="h-9 rounded-md border-line bg-canvas py-0 text-sm text-ink focus:border-primary-600 focus:ring-primary-600"></label>
            <label class="flex items-center gap-1.5 text-xs text-muted">To
                <input type="date" wire:model.live="filters.to" class="h-9 rounded-md border-line bg-canvas py-0 text-sm text-ink focus:border-primary-600 focus:ring-primary-600"></label>
        </x-slot:filters>

        @foreach ($rows as $log)
            <tr wire:key="audit-{{ $log->id }}">
                <td class="whitespace-nowrap px-3 py-2.5 text-muted">{{ $log->created_at?->format('d M Y H:i') }}</td>
                <td class="whitespace-nowrap px-3 py-2.5">{{ $log->actor_label ?? 'System' }}</td>
                <td class="whitespace-nowrap px-3 py-2.5"><x-badge :text="$log->action" :color="\App\Livewire\Admin\AuditTrail::tone($log->action)" light sm /></td>
                <td class="whitespace-nowrap px-3 py-2.5 text-muted">{{ \App\Livewire\Admin\AuditTrail::subjectLabel($log) }}</td>
                <td class="whitespace-nowrap px-3 py-2.5 text-right">
                    <button type="button" wire:click="showDetail({{ $log->id }})" class="rounded px-1.5 py-1 text-xs font-medium text-primary-600 hover:bg-surface-2">Details</button>
                </td>
            </tr>
        @endforeach
    </x-sms.data-table>

    <x-slide wire="detailOpen" title="Audit entry" size="xl">
        @if ($detail)
            <dl class="grid grid-cols-[7rem_1fr] gap-x-3 gap-y-2 text-sm">
                <dt class="text-muted">When</dt><dd>{{ $detail->created_at?->format('d M Y H:i:s') }}</dd>
                <dt class="text-muted">User</dt><dd>{{ $detail->actor_label ?? 'System' }}</dd>
                <dt class="text-muted">Action</dt><dd>{{ $detail->action }}</dd>
                <dt class="text-muted">Record</dt><dd>{{ \App\Livewire\Admin\AuditTrail::subjectLabel($detail) }}</dd>
                <dt class="text-muted">IP address</dt><dd>{{ $detail->ip_address ?? '—' }}</dd>
            </dl>
            @foreach (['before' => 'Before', 'after' => 'After'] as $field => $label)
                <h3 class="mb-1 mt-5 text-xs font-semibold uppercase tracking-wide text-muted">{{ $label }}</h3>
                <pre class="overflow-x-auto whitespace-pre-wrap break-words rounded-md border border-line bg-canvas p-3 font-mono text-xs text-ink">{{ $detail->{$field} ? json_encode($detail->{$field}, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '—' }}</pre>
            @endforeach
        @endif
    </x-slide>
</div>
