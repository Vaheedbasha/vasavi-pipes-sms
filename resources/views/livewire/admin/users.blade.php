<div>
    <x-sms.page-header title="Users" description="Who can sign in, and what they can do. Accounts are disabled, never deleted, so the audit trail stays intact.">
        <x-slot:actions>
            <x-button text="Create user" icon="user-plus" wire:click="openCreate" />
        </x-slot:actions>
    </x-sms.page-header>

    @if ($tempPassword)
        <div class="mb-4 rounded-lg border border-accent/60 bg-accent/10 p-4" role="alert">
            <p class="text-sm font-semibold text-ink">{{ $tempFor }}</p>
            <p class="mt-1 text-sm text-muted">Temporary password (shown once, copy it now and give it to the user privately). They must change it at first sign-in.</p>
            <div class="mt-3 flex flex-wrap items-center gap-2" x-data="{ copied: false }">
                <code class="rounded-md border border-line bg-surface px-3 py-1.5 font-mono text-base tracking-wide text-ink select-all">{{ $tempPassword }}</code>
                <x-button sm outline color="secondary" icon="clipboard" text="Copy"
                          x-on:click="navigator.clipboard.writeText({{ \Illuminate\Support\Js::from($tempPassword) }}); copied = true; setTimeout(() => copied = false, 2000)" />
                <span x-show="copied" x-cloak class="text-xs text-success">Copied</span>
                <x-button sm color="primary" text="Done, I have noted it" wire:click="dismissPassword" class="ml-auto" />
            </div>
        </div>
    @endif

    <x-sms.data-table
        :columns="[
            ['key' => 'name', 'label' => 'Name', 'sortable' => true],
            ['key' => 'email', 'label' => 'Email', 'sortable' => true],
            ['key' => 'role', 'label' => 'Role', 'sortable' => true],
            ['key' => 'status', 'label' => 'Status', 'sortable' => true],
            ['key' => 'created', 'label' => 'Created', 'sortable' => true],
            ['key' => 'actions', 'label' => 'Actions', 'align' => 'right'],
        ]"
        :rows="$rows" :sort-by="$sortBy" :sort-dir="$sortDir" :term="$search" :chips="$chips" :per-page="$perPage"
        placeholder="Search name or email" empty-icon="users" empty-title="No users yet" empty-description="Create the first account to get started.">

        <x-slot:filters>
            <select wire:model.live="filters.role" aria-label="Filter by role" class="h-9 rounded-md border-line bg-canvas py-0 pl-3 pr-8 text-sm text-ink focus:border-primary-600 focus:ring-primary-600">
                <option value="">All roles</option>
                @foreach ($roles as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
            <select wire:model.live="filters.status" aria-label="Filter by status" class="h-9 rounded-md border-line bg-canvas py-0 pl-3 pr-8 text-sm text-ink focus:border-primary-600 focus:ring-primary-600">
                <option value="">Any status</option>
                <option value="active">Active</option>
                <option value="disabled">Disabled</option>
            </select>
        </x-slot:filters>

        @foreach ($rows as $user)
            <tr wire:key="user-{{ $user->id }}">
                <td class="whitespace-nowrap px-3 py-2.5 font-medium">{{ $user->name }} @if ($user->id === $me) <span class="ml-1 text-xs font-normal text-muted">(you)</span> @endif</td>
                <td class="px-3 py-2.5 text-muted">{{ $user->email }}</td>
                <td class="px-3 py-2.5">{{ $user->role->label() }}</td>
                <td class="px-3 py-2.5"><x-sms.status-badge :status="$user->is_active ? 'active' : 'disabled'" /></td>
                <td class="whitespace-nowrap px-3 py-2.5 text-muted">{{ $user->created_at?->format('d M Y') }}</td>
                <td class="whitespace-nowrap px-3 py-2.5 text-right">
                    @if ($user->id !== $me)
                        <button type="button" wire:click="openRole({{ $user->id }})" class="rounded px-1.5 py-1 text-xs font-medium text-primary-600 hover:bg-surface-2">Change role</button>
                        <button type="button" wire:click="askResetPassword({{ $user->id }})" class="rounded px-1.5 py-1 text-xs font-medium text-primary-600 hover:bg-surface-2">Reset password</button>
                        @if ($user->is_active)
                            <button type="button" wire:click="askDisable({{ $user->id }})" class="rounded px-1.5 py-1 text-xs font-medium text-danger hover:bg-surface-2">Disable</button>
                        @else
                            <button type="button" wire:click="enable({{ $user->id }})" class="rounded px-1.5 py-1 text-xs font-medium text-success hover:bg-surface-2">Enable</button>
                        @endif
                    @else
                        <span class="text-xs text-muted">Manage in account menu</span>
                    @endif
                </td>
            </tr>
        @endforeach
    </x-sms.data-table>

    <x-modal wire="createOpen" title="Create user" size="lg">
        <form wire:submit="create" id="create-user" class="space-y-4">
            <p class="text-sm text-muted">A temporary password is generated and shown once. The user must set their own password at first sign-in.</p>
            <x-input wire:model="name" label="Name *" autocomplete="off" />
            <x-input wire:model="email" type="email" label="Login email *" autocomplete="off" />
            <x-select.native wire:model="role" label="Access (role) *">
                <option value="">Choose a role</option>
                @foreach ($roles as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </x-select.native>
            <p class="text-xs text-muted">Admin: everything, including approvals, costs and users. Stores Operator: day-to-day stock entries, quantity views only.</p>
        </form>
        <x-slot:footer>
            <x-button text="Cancel" color="secondary" outline wire:click="$set('createOpen', false)" />
            <x-button text="Create user" type="submit" form="create-user" />
        </x-slot:footer>
    </x-modal>

    <x-modal wire="roleOpen" title="Change role" size="md">
        <form wire:submit="saveRole" id="change-role" class="space-y-3">
            <x-select.native wire:model="newRole" label="Role *">
                @foreach ($roles as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </x-select.native>
        </form>
        <x-slot:footer>
            <x-button text="Cancel" color="secondary" outline wire:click="$set('roleOpen', false)" />
            <x-button text="Save role" type="submit" form="change-role" />
        </x-slot:footer>
    </x-modal>
</div>
