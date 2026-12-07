<div class="mx-auto max-w-6xl px-4 py-6 sm:px-6">
    <div class="mb-6 flex items-center justify-between gap-3 border-b border-line pb-4">
        <div class="flex items-center gap-2.5">
            <div class="flex size-8 items-center justify-center rounded-md bg-navy text-xs font-semibold text-white">VP</div>
            <div class="leading-tight">
                <div class="text-sm font-semibold">Vasavi Pipes</div>
                <div class="text-xs text-muted">Design system · Milestone 0</div>
            </div>
        </div>
        <x-theme-switch />
    </div>

    <x-sms.page-header title="Style guide" description="Shared visual patterns every screen is built from. Dark palette is a proposal awaiting approval.">
        <x-slot:actions>
            <x-button text="Secondary action" color="secondary" outline />
            <x-button text="Primary action" icon="plus" />
        </x-slot:actions>
    </x-sms.page-header>

    <div class="space-y-5">
        <x-sms.panel title="Colour tokens" description="Approved light tokens (docs/05 §3). Dark values are proposed.">
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                @foreach ($palette as [$name, $hex, $use])
                    <div class="min-w-0">
                        <div class="h-12 rounded-md border border-line" style="background: {{ $hex }}"></div>
                        <div class="mt-1.5 text-xs font-medium">{{ $name }}</div>
                        <div class="tnum text-xs text-muted">{{ $hex }}</div>
                        <div class="truncate text-xs text-muted" title="{{ $use }}">{{ $use }}</div>
                    </div>
                @endforeach
            </div>
        </x-sms.panel>

        <x-sms.panel title="Typography" description="Inter. Quantities and dates use tabular figures.">
            <div class="space-y-1">
                <div class="text-xl font-semibold tracking-tight">Page title · 20/600</div>
                <div class="text-sm font-semibold">Section heading · 14/600</div>
                <div class="text-sm">Body text · 14/400. Outward voucher OUT-0012 posted by Vaheed on 05 Dec 2026.</div>
                <div class="text-xs text-muted">Helper and metadata · 12/400 muted</div>
                <div class="tnum text-sm">1,234.50 &nbsp; 98.00 &nbsp; 7,005.25 &nbsp; (tabular figures align)</div>
            </div>
        </x-sms.panel>

        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <x-sms.kpi label="Active items" value="32" hint="3 below minimum" tone="warning" />
            <x-sms.kpi label="Stock valuation" value="₹ 4,94,260.87" hint="At weighted average cost" />
            <x-sms.kpi label="Outward this month" value="58" hint="vouchers posted" />
            <x-sms.kpi label="Waiting for approval" value="6" hint="Needs an Admin" tone="danger" />
        </div>

        <x-sms.panel title="Buttons">
            <div class="flex flex-wrap items-center gap-2">
                <x-button text="Save and post" icon="check" />
                <x-button text="Save draft" color="secondary" outline />
                <x-button text="Reverse" color="red" outline />
                <x-button text="Approve" color="green" light />
                <x-button text="Small" sm />
                <x-button text="Extra small" xs color="secondary" flat />
                <x-button text="Loading" wire:click="showToast('info')" loading="showToast" />
                <x-button text="Disabled" disabled />
            </div>
        </x-sms.panel>

        <x-sms.panel title="Form controls" description="Labels above fields; required fields marked; hints and errors beneath.">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-input wire:model="sampleText" label="Voucher reference *" hint="Printed on the supplier invoice" />
                <x-select.styled wire:model="sampleSelect" label="Supplier *" searchable :options="[
                    ['label' => 'Kaveri Industrial Supplies', 'value' => 1],
                    ['label' => 'Godavari Safety Supplies', 'value' => 2],
                    ['label' => 'Pragati Tools and Hardware', 'value' => 3],
                ]" />
                <x-input label="Invoice number" value="INV-2026-118" />
                <x-input label="Quantity" value="" hint="Required" invalid />
                <x-textarea label="Notes" hint="Optional" rows="2" class="sm:col-span-2" />
            </div>
        </x-sms.panel>

        <x-sms.panel title="Status badges" description="Always text plus icon; colour is never the only signal.">
            <div class="flex flex-wrap gap-2">
                @foreach (['draft', 'pending_approval', 'approved', 'rejected', 'posted', 'reversed', 'active', 'disabled', 'low_stock'] as $s)
                    <x-sms.status-badge :status="$s" />
                @endforeach
            </div>
        </x-sms.panel>

        <x-sms.panel title="Data table" description="Sample only; the shared data-table (filters, chips, bulk actions) arrives in Milestone 4." flush>
            <div class="overflow-x-auto">
                <x-table :headers="$headers" :rows="$rows" compact>
                    @interact('column_status', $row)
                        <x-sms.status-badge :status="$row['status']" />
                    @endinteract
                </x-table>
            </div>
        </x-sms.panel>

        <div class="grid gap-5 lg:grid-cols-2">
            <x-sms.panel title="Feedback and confirmation" description="Toasts for outcomes; a dialog before irreversible actions.">
                <div class="flex flex-wrap gap-2">
                    <x-button text="Success toast" color="green" light wire:click="showToast('success')" />
                    <x-button text="Error toast" color="red" light wire:click="showToast('error')" />
                    <x-button text="Info toast" color="secondary" light wire:click="showToast('info')" />
                    <x-button text="Confirm dialog" outline wire:click="askConfirmation" />
                </div>
            </x-sms.panel>

            <x-sms.panel title="Empty state" flush>
                <x-sms.empty-state title="Start your first Inward" description="Record goods received from a supplier to bring stock on hand.">
                    <x-button text="New inward" icon="plus" sm />
                </x-sms.empty-state>
            </x-sms.panel>
        </div>

        <x-sms.panel title="Chart container" description="Charts use Chart.js behind one wrapper (Milestone 7). One chart per row, fixed height, title and active filters stated.">
            <div class="flex h-56 items-center justify-center rounded-md border border-dashed border-line text-sm text-muted">
                Chart area · 400px high on analytics pages
            </div>
        </x-sms.panel>
    </div>
</div>
