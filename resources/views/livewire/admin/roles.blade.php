<div>
    <x-sms.page-header title="Roles" description="Create roles and choose which modules and actions each one may use. Users, Roles, Settings, the Audit Trail and the Recycle Bin stay Admin-only.">
        <x-slot:actions>
            <x-button text="Create role" icon="plus" wire:click="openCreate" />
        </x-slot:actions>
    </x-sms.page-header>

    <x-sms.panel flush :title="$roles->count().' roles'">
        <div class="sms-scroll overflow-x-auto">
            <table class="w-full text-sm sm:min-w-[36rem]">
                <thead class="border-b border-line bg-surface-2/60 text-xs uppercase tracking-wide text-muted">
                    <tr>
                        <th scope="col" class="px-3 py-2 text-left font-medium">Role</th>
                        <th scope="col" class="px-3 py-2 text-left font-medium">What it is for</th>
                        <th scope="col" class="px-3 py-2 text-right font-medium">Permissions</th>
                        <th scope="col" class="px-3 py-2 text-right font-medium">Users</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line text-ink">
                    @foreach ($roles as $role)
                        <x-sms.row wire:key="role-{{ $role->id }}">
                            <td class="whitespace-nowrap px-3 py-2.5">
                                <button type="button" data-row-open wire:click="openEdit({{ $role->id }})" class="font-medium hover:text-primary-600 hover:underline">{{ $role->name }}</button>
                                @if ($role->is_system) <x-badge text="Built in" color="gray" light sm /> @endif
                            </td>
                            <td class="px-3 py-2.5 text-muted">{{ $role->description }}</td>
                            <td class="px-3 py-2.5 text-right tabular-nums">{{ $role->isAdminRole() ? 'All' : count($role->permissionKeys()) }}</td>
                            <td class="px-3 py-2.5 text-right tabular-nums">{{ $role->users_count }}</td>
                        </x-sms.row>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-sms.panel>

    <x-modal wire="formOpen" :title="$roleId ? ($editingAdmin ? 'Admin role' : 'Edit role') : 'Create role'" size="4xl">
        <form wire:submit="save" id="role-form" class="space-y-4">
            @if ($editingAdmin)
                <p class="rounded-md border border-line bg-surface-2 p-3 text-sm text-muted">Admin always has full access and cannot be changed.</p>
            @endif
            <div class="grid gap-3 sm:grid-cols-2">
                <x-input wire:model="name" label="Role name *" :disabled="$editingSystem" autocomplete="off" />
                <x-input wire:model="description" label="What it is for" :disabled="$editingAdmin" maxlength="255" />
            </div>

            <div class="sms-scroll overflow-x-auto rounded-lg border border-line">
                <table class="w-full text-sm">
                    <thead class="border-b border-line bg-surface-2/60 text-xs uppercase tracking-wide text-muted">
                        <tr>
                            <th scope="col" class="px-3 py-2 text-left font-medium">Module</th>
                            @foreach ($actions as $label)
                                <th scope="col" class="px-2 py-2 text-center font-medium">{{ $label }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @php $group = null; @endphp
                        @foreach ($modules as $module => $def)
                            @if ($def['group'] !== $group)
                                @php $group = $def['group']; @endphp
                                <tr class="bg-surface-2/40"><th colspan="{{ count($actions) + 1 }}" scope="colgroup" class="px-3 py-1.5 text-left text-xs font-semibold uppercase tracking-wide text-muted">{{ $group }}</th></tr>
                            @endif
                            <tr wire:key="perm-{{ $module }}">
                                <th scope="row" class="whitespace-nowrap px-3 py-2 text-left font-medium text-ink">{{ $def['label'] }}</th>
                                @foreach ($actions as $action => $label)
                                    <td class="px-2 py-2 text-center">
                                        @if (in_array($action, $def['actions'], true))
                                            <input type="checkbox" value="{{ $module }}.{{ $action }}" wire:model="perms" @disabled($editingAdmin) @checked($editingAdmin)
                                                   aria-label="{{ $def['label'] }}: {{ $label }}" class="rounded border-line text-primary-600 focus:ring-primary-600">
                                        @else
                                            <span class="text-muted/50" aria-hidden="true">·</span>
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                        <tr class="bg-surface-2/40"><th colspan="{{ count($actions) + 1 }}" scope="colgroup" class="px-3 py-1.5 text-left text-xs font-semibold uppercase tracking-wide text-muted">Money</th></tr>
                        <tr>
                            <th scope="row" class="px-3 py-2 text-left font-medium text-ink">Prices, values and cost reports</th>
                            <td class="px-2 py-2 text-center"><input type="checkbox" value="money.view" wire:model="perms" @disabled($editingAdmin) @checked($editingAdmin) aria-label="See prices, values and cost reports" class="rounded border-line text-primary-600 focus:ring-primary-600"></td>
                            <td colspan="{{ count($actions) - 1 }}" class="px-2 py-2 text-xs text-muted">Without this, the role sees quantities only, everywhere.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p class="text-xs text-muted">Ticking any action on a module also gives View for it. "Create / draft" covers entering and editing your own drafts; "Edit any" edits other people's records.</p>
            @error('name') <p class="text-sm text-danger">{{ $message }}</p> @enderror
            @error('perms.*') <p class="text-sm text-danger">{{ $message }}</p> @enderror
        </form>
        <x-slot:footer>
            @if ($roleId && ! $editingSystem)
                <x-button text="Delete role" color="red" outline wire:click="askDelete({{ $roleId }})" class="mr-auto" />
            @endif
            <x-button text="Cancel" color="secondary" outline wire:click="$set('formOpen', false)" />
            @unless ($editingAdmin)
                <x-button text="Save role" type="submit" form="role-form" />
            @endunless
        </x-slot:footer>
    </x-modal>
</div>
