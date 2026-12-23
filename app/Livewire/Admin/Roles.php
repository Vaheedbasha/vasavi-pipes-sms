<?php

namespace App\Livewire\Admin;

use App\Models\AccessRole;
use App\Services\AuditLogger;
use App\Support\Permissions;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use TallStackUI\Traits\Interactions;

/** Administration > Roles (Admin only): create roles and choose which modules and actions each one may use. */
#[Layout('layouts.app', ['crumbs' => [['Administration & Control'], ['Roles']]])]
#[Title('Roles')]
class Roles extends Component
{
    use Interactions;

    public bool $formOpen = false;

    #[Locked]
    public ?int $roleId = null;

    public string $name = '';

    public string $description = '';

    /** @var list<string> permission keys ticked in the matrix */
    public array $perms = [];

    public function mount(): void
    {
        Gate::authorize('admin-only');
    }

    public function openCreate(): void
    {
        Gate::authorize('admin-only');
        $this->reset('roleId', 'name', 'description', 'perms');
        $this->resetValidation();
        $this->formOpen = true;
    }

    public function openEdit(int $id): void
    {
        Gate::authorize('admin-only');
        $role = AccessRole::findOrFail($id);

        $this->roleId = $role->id;
        $this->name = $role->name;
        $this->description = (string) $role->description;
        $this->perms = $role->permissionKeys();
        $this->resetValidation();
        $this->formOpen = true;
    }

    public function save(): void
    {
        Gate::authorize('admin-only');
        $role = $this->roleId ? AccessRole::findOrFail($this->roleId) : null;

        if ($role?->isAdminRole()) {
            $this->addError('name', 'The Admin role always has full access and cannot be changed.');

            return;
        }

        $rules = [
            'description' => ['nullable', 'string', 'max:255'],
            'perms' => ['array'],
            'perms.*' => ['string', Rule::in(Permissions::all())],
        ];
        // The built-in Stores Operator keeps its name; custom roles are named freely but uniquely.
        if (! $role?->is_system) {
            $rules['name'] = ['required', 'string', 'max:60', Rule::unique('access_roles', 'name')->ignore($role?->getKey())];
        }
        $this->validate($rules, attributes: ['name' => 'role name']);

        $keys = $this->normalised($this->perms);
        $before = $role?->permissionKeys();

        if ($role === null) {
            $role = AccessRole::create(['name' => trim($this->name), 'slug' => $this->freshSlug(trim($this->name)), 'description' => trim($this->description) ?: null, 'is_system' => false]);
            $role->syncPermissions($keys);
            AuditLogger::record('role.created', $role, after: ['name' => $role->name, 'permissions' => $keys]);
        } else {
            $role->forceFill(['description' => trim($this->description) ?: null] + ($role->is_system ? [] : ['name' => trim($this->name)]))->save();
            $role->syncPermissions($keys);
            AuditLogger::record('role.updated', $role, ['permissions' => $before], ['name' => $role->name, 'permissions' => $keys]);
        }

        $this->formOpen = false;
        $this->toast()->success('Role saved', "{$role->name} now has ".count($keys).' permission'.(count($keys) === 1 ? '' : 's').'. Users with this role get it at their next page load.')->send();
    }

    public function askDelete(int $id): void
    {
        Gate::authorize('admin-only');
        $role = AccessRole::findOrFail($id);

        if ($reason = $this->deleteBlockedReason($role)) {
            $this->toast()->error('Cannot delete this role', $reason)->send();

            return;
        }

        $this->dialog()
            ->question("Delete the role \"{$role->name}\"?", 'This cannot be undone. No user holds this role.')
            ->confirm('Delete role', 'delete', $id)
            ->cancel('Cancel')
            ->send();
    }

    public function delete(int $id): void
    {
        Gate::authorize('admin-only');
        $role = AccessRole::findOrFail($id);

        if ($reason = $this->deleteBlockedReason($role)) {
            $this->toast()->error('Cannot delete this role', $reason)->send();

            return;
        }

        AuditLogger::record('role.deleted', $role, ['name' => $role->name, 'permissions' => $role->permissionKeys()]);
        $role->delete();
        $this->formOpen = false;
        $this->toast()->success('Role deleted')->send();
    }

    private function deleteBlockedReason(AccessRole $role): ?string
    {
        if ($role->is_system) {
            return 'Admin and Stores Operator are built in and cannot be deleted.';
        }

        $count = $role->users()->count();

        return $count > 0 ? "{$count} ".Str::plural('user', $count).' still hold this role. Move them to another role first.' : null;
    }

    /**
     * Any action on a module needs that module's "view", so it is added when missing. @param  array<int, mixed>  $keys
     *
     * @return list<string>
     */
    private function normalised(array $keys): array
    {
        $keys = array_values(array_unique(array_filter($keys, fn ($k) => is_string($k) && Permissions::isValid($k))));
        foreach ($keys as $key) {
            [$module] = explode('.', $key);
            if ($module !== 'money' && Permissions::isValid("{$module}.view") && ! in_array("{$module}.view", $keys, true)) {
                $keys[] = "{$module}.view";
            }
        }

        return $keys;
    }

    private function freshSlug(string $name): string
    {
        $base = Str::slug($name, '_') ?: 'role';
        $slug = $base;
        for ($i = 2; AccessRole::query()->where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}_{$i}";
        }

        return $slug;
    }

    public function render(): View
    {
        return view('livewire.admin.roles', [
            'roles' => AccessRole::query()->withCount('users')->orderByDesc('is_system')->orderBy('name')->get(),
            'modules' => Permissions::modules(),
            'actions' => Permissions::ACTIONS,
            'editingAdmin' => $this->roleId !== null && AccessRole::query()->whereKey($this->roleId)->where('slug', AccessRole::ADMIN)->exists(),
            'editingSystem' => $this->roleId !== null && AccessRole::query()->whereKey($this->roleId)->where('is_system', true)->exists(),
        ]);
    }
}
