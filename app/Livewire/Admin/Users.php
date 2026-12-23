<?php

namespace App\Livewire\Admin;

use App\Livewire\Concerns\HasDataTable;
use App\Models\AccessRole;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use TallStackUi\Traits\Interactions;

/** Administration > Users (Admin only): create accounts, change role, reset password, disable/enable. */
#[Layout('layouts.app', ['crumbs' => [['Administration & Control'], ['Users']]])]
#[Title('Users')]
class Users extends Component
{
    use HasDataTable;
    use Interactions;

    public bool $createOpen = false;

    public string $name = '';

    public string $email = '';

    public string $role = '';

    /** The user pop-up a row opens: details plus the actions an Admin may take. */
    public bool $viewOpen = false;

    #[Locked]
    public ?int $viewId = null;

    public bool $roleOpen = false;

    public ?int $roleUserId = null;

    public string $newRole = '';

    /** Shown once, only to the acting Admin; never stored or logged. */
    public ?string $tempPassword = null;

    public string $tempFor = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', User::class);
    }

    protected function tableQuery(): Builder
    {
        return User::query()->with('accessRole:id,name,slug')
            ->when($this->filter('role'), function (Builder $q, $v) {
                $slug = AccessRole::query()->whereKey($v)->value('slug');
                // Users never given a role explicitly count as the built-in role matching their base kind.
                $q->where(fn (Builder $w) => $w->where('access_role_id', $v)
                    ->orWhere(fn (Builder $n) => $n->whereNull('access_role_id')->where('role', $slug === AccessRole::ADMIN ? 'admin' : 'stores_operator')->when(! in_array($slug, [AccessRole::ADMIN, AccessRole::OPERATOR], true), fn ($x) => $x->whereRaw('1 = 0'))));
            })
            ->when($this->filter('status'), fn (Builder $q, $v) => $q->where('is_active', $v === 'active'));
    }

    protected function searchable(): array
    {
        return ['name', 'email'];
    }

    protected function sortable(): array
    {
        return ['name' => 'name', 'email' => 'email', 'role' => 'role', 'status' => 'is_active', 'created' => 'created_at'];
    }

    protected function defaultSort(): array
    {
        return ['name', 'asc'];
    }

    public function openCreate(): void
    {
        Gate::authorize('create', User::class);
        $this->reset('name', 'email', 'role');
        $this->resetValidation();
        $this->createOpen = true;
    }

    public function create(): void
    {
        Gate::authorize('create', User::class);

        $data = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email:rfc', 'max:255', Rule::unique('users', 'email')],
            'role' => ['required', Rule::exists('access_roles', 'id')],
        ], attributes: ['email' => 'login email', 'role' => 'access (role)']);

        [$user, $password] = User::provision(trim($data['name']), strtolower(trim($data['email'])), AccessRole::findOrFail((int) $data['role']));

        $this->createOpen = false;
        $this->announce($user, $password, 'User created');
    }

    public function openView(int $id): void
    {
        Gate::authorize('viewAny', User::class);
        $this->viewId = User::findOrFail($id)->id;
        $this->viewOpen = true;
    }

    #[Computed]
    public function viewing(): ?User
    {
        return $this->viewId === null ? null : User::query()->find($this->viewId);
    }

    public function openRole(int $id): void
    {
        $user = User::findOrFail($id);
        Gate::authorize('update', $user);

        $this->viewOpen = false;
        $this->roleUserId = $user->id;
        $this->newRole = (string) $user->effectiveAccessRole()->id;
        $this->resetValidation();
        $this->roleOpen = true;
    }

    public function saveRole(): void
    {
        $user = User::findOrFail($this->roleUserId);
        Gate::authorize('update', $user);
        $this->validate(['newRole' => ['required', Rule::exists('access_roles', 'id')]], attributes: ['newRole' => 'role']);

        $role = AccessRole::findOrFail((int) $this->newRole);
        if ($role->id !== $user->effectiveAccessRole()->id) {
            if ($reason = $user->adminChangeBlockedFor(Auth::user())) {
                $this->addError('newRole', $reason);

                return;
            }

            $user->assignAccessRole($role);
            $this->toast()->success('Role updated', "{$user->name} is now {$role->name}.")->send();
        }

        $this->roleOpen = false;
    }

    public function askResetPassword(int $id): void
    {
        $user = User::findOrFail($id);
        Gate::authorize('update', $user);

        if ($user->is(Auth::user())) {
            $this->toast()->error('Not allowed', 'Change your own password from your account menu.')->send();

            return;
        }

        $this->dialog()
            ->question("Reset password for {$user->name}?", 'A new temporary password is shown once. They are signed out everywhere and must set their own password at next sign-in.')
            ->confirm('Reset password', 'resetPassword', $id)
            ->cancel('Cancel')
            ->send();
    }

    public function resetPassword(int $id): void
    {
        $user = User::findOrFail($id);
        Gate::authorize('update', $user);

        if ($user->is(Auth::user())) {
            return;
        }

        $this->announce($user, $user->issueTemporaryPassword(), 'Password reset');
    }

    public function askDisable(int $id): void
    {
        $user = User::findOrFail($id);
        Gate::authorize('update', $user);

        if ($reason = $user->adminChangeBlockedFor(Auth::user())) {
            $this->toast()->error('Not allowed', $reason)->send();

            return;
        }

        $this->dialog()
            ->question("Disable {$user->name}?", 'They are signed out immediately and cannot sign in until you enable the account again.')
            ->confirm('Disable user', 'disable', $id)
            ->cancel('Cancel')
            ->send();
    }

    public function disable(int $id): void
    {
        $user = User::findOrFail($id);
        Gate::authorize('update', $user);

        if ($reason = $user->adminChangeBlockedFor(Auth::user())) {
            $this->toast()->error('Not allowed', $reason)->send();

            return;
        }

        $user->disable();
        $this->toast()->success('User disabled', 'Their sessions were revoked.')->send();
    }

    public function enable(int $id): void
    {
        $user = User::findOrFail($id);
        Gate::authorize('update', $user);

        $user->enable();
        $this->toast()->success('User enabled', "{$user->name} can sign in again.")->send();
    }

    public function dismissPassword(): void
    {
        $this->tempPassword = null;
        $this->tempFor = '';
    }

    private function announce(User $user, string $password, string $title): void
    {
        $this->tempPassword = $password;
        $this->tempFor = "{$title}: {$user->email}";
    }

    public function render(): View
    {
        $chips = collect([
            $this->filter('role') ? ['label' => 'Role: '.(AccessRole::query()->whereKey($this->filter('role'))->value('name') ?? $this->filter('role')), 'clear' => 'role'] : null,
            $this->filter('status') ? ['label' => 'Status: '.ucfirst((string) $this->filter('status')), 'clear' => 'status'] : null,
        ])->filter()->values()->all();

        return view('livewire.admin.users', [
            'rows' => $this->rows(),
            'roles' => AccessRole::query()->orderByDesc('is_system')->orderBy('name')->pluck('name', 'id')->all(),
            'chips' => $chips,
            'me' => Auth::id(),
        ]);
    }
}
