<div>
    <x-sms.page-header title="Settings" description="Company details, financial year, notifications and retention. Changes are recorded in the Audit Trail." />

    <div class="grid gap-4 lg:grid-cols-3">
        <form wire:submit="save" class="space-y-4 lg:col-span-2">
            <x-sms.panel title="Company">
                <x-input wire:model="company_name" label="Company name *" />
            </x-sms.panel>

            <x-sms.panel title="Financial year" description="Used by every report's financial-year filter.">
                <x-select.native wire:model="fy_start_month" label="Financial year starts in">
                    @foreach ($months as $n => $label) <option value="{{ $n }}">{{ $label }}</option> @endforeach
                </x-select.native>
                <p class="mt-1 text-xs text-muted">Default April (1 April to 31 March).</p>
            </x-sms.panel>

            <x-sms.panel title="Notifications" description="In-app (bell) notifications are always on. Email needs a mail provider configured on the server (see Send test email).">
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-toggle wire:model="notify_low_stock" label="Alert Admins when stock falls to its minimum" class="sm:col-span-2" />
                    <x-input wire:model="notification_email" type="text" label="Notification email addresses" hint="Several allowed: separate them with commas (up to 10)." />
                    <div class="flex items-end"><x-toggle wire:model="email_notifications_enabled" label="Also send notifications by email" /></div>
                    <div class="sm:col-span-2">
                        <x-button text="Send test email" icon="envelope" color="secondary" outline wire:click="sendTestEmail" loading="sendTestEmail" />
                        <p class="mt-1 text-xs text-muted">Sends one message to every saved address, so you can check the server's mail setup.</p>
                    </div>
                </div>
            </x-sms.panel>

            <x-sms.panel title="Retention">
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-input wire:model="recycle_retention_days" type="number" min="1" max="365" label="Keep Recycle Bin items (days)" />
                    <x-input wire:model="backup_retention_days" type="number" min="1" max="365" label="Keep backups (days)" />
                </div>
            </x-sms.panel>

            <div class="flex justify-end">
                <x-button type="submit" text="Save settings" icon="check" loading="save" />
            </div>
        </form>

        <div class="space-y-4">
            <x-sms.panel title="Backups" description="A full database and uploads backup.">
                <p class="text-sm text-muted">Latest: <span class="text-ink">{{ $latestBackup ?? 'none yet' }}</span></p>
                <x-button class="mt-3" text="Run backup now" icon="circle-stack" color="secondary" outline wire:click="askBackup" />
            </x-sms.panel>

            <x-sms.panel title="Demo data" description="Fictional records to try every screen. Remove them before real use.">
                <div class="flex flex-wrap gap-2">
                    <x-button text="Load demo data" icon="beaker" color="secondary" outline wire:click="openDemoLoad" :disabled="(bool) $loadBlocked" />
                    <x-button text="Delete demo data" icon="trash" color="red" outline wire:click="openDemoDelete" :disabled="(bool) $wipeBlocked" />
                </div>
                @if ($loadBlocked) <p class="mt-2 text-xs text-muted">Load: {{ $loadBlocked }}</p> @endif
                @if ($wipeBlocked) <p class="mt-2 text-xs text-muted">Delete: {{ $wipeBlocked }}</p> @endif
            </x-sms.panel>
        </div>
    </div>

    <x-modal wire="demoLoadOpen" title="Load demo data" size="lg">
        <p class="text-sm text-muted">Fills the empty system with fictional items, suppliers, departments, machines and posted transactions. It also creates a demo Stores Operator login.</p>
        <div class="mt-4"><x-toggle wire:model="extended" label="Also add about 2.5 years of monthly history (richer reports; can take 1 to 3 minutes, keep this page open)" /></div>
        <x-slot:footer>
            <x-button text="Cancel" color="secondary" outline wire:click="$set('demoLoadOpen', false)" />
            <x-button text="Load demo data" wire:click="loadDemo" loading="loadDemo" />
        </x-slot:footer>
    </x-modal>

    <x-modal wire="demoDeleteOpen" title="Delete demo data" size="lg">
        <p class="text-sm text-muted">Permanently removes ALL items, suppliers, categories, departments, machines, stock and vouchers, and the demo Stores Operator login. Users, units of measure and settings are kept. Only allowed while no real record has been added.</p>
        <div class="mt-4"><x-input wire:model="confirmText" label="Type DELETE DEMO DATA to confirm" autocomplete="off" /></div>
        <x-slot:footer>
            <x-button text="Cancel" color="secondary" outline wire:click="$set('demoDeleteOpen', false)" />
            <x-button text="Delete demo data" color="red" wire:click="deleteDemo" loading="deleteDemo" />
        </x-slot:footer>
    </x-modal>
</div>
