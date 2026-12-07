<?php

namespace App\Livewire\Auth;

use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Livewire\Component;
use SensitiveParameter;
use TallStackUi\Traits\Interactions;

/**
 * Set a new password. Forced after an Admin-issued temporary password (standalone card, nothing else
 * reachable); voluntary otherwise (inside the shell, current password required).
 */
class ChangePassword extends Component
{
    use Interactions;

    public string $current_password = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function forced(): bool
    {
        return (bool) Auth::user()?->must_change_password;
    }

    /** @return array{length: bool, letters: bool, numbers: bool} */
    public function checks(): array
    {
        return [
            'length' => mb_strlen($this->password) >= 12,
            'letters' => (bool) preg_match('/\pL/u', $this->password),
            'numbers' => (bool) preg_match('/\pN/u', $this->password),
        ];
    }

    public function save(): ?RedirectResponse
    {
        /** @var User $user */
        $user = Auth::user();

        $rules = [
            'password' => ['required', 'confirmed', Password::min(12)->letters()->numbers()],
        ];

        if (! $this->forced()) {
            $rules['current_password'] = ['required', 'current_password'];
        }

        $this->validate($rules, [
            'current_password.required' => 'Enter your current password.',
            'current_password.current_password' => 'That is not your current password.',
            'password.required' => 'Enter a new password.',
            'password.confirmed' => 'The two passwords do not match.',
        ]);

        if (Hash::check($this->password, $user->getAuthPassword())) {
            $this->addError('password', 'Choose a password different from your current one.');

            return null;
        }

        $this->apply($user, $this->password);
        $this->reset('current_password', 'password', 'password_confirmation');

        $this->toast()->success('Password changed', 'Use it the next time you sign in.')->flash()->send();

        return redirect()->route('sms.home');
    }

    private function apply(User $user, #[SensitiveParameter] string $plain): void
    {
        $user->forceFill([
            'password' => $plain,
            'must_change_password' => false,
            'remember_token' => Str::random(60),
        ])->save();

        AuditLogger::record('user.password_changed', $user, actor: $user);

        // Keep this session valid for the panels that compare the stored password hash, and rotate its id.
        $guard = Auth::guard('web');
        session()->put('password_hash_web', method_exists($guard, 'hashPasswordForCookie') ? $guard->hashPasswordForCookie($user->getAuthPassword()) : $user->getAuthPassword());
        session()->regenerate();
    }

    public function render(): View
    {
        $forced = $this->forced();

        return view('livewire.auth.change-password', ['forced' => $forced, 'checks' => $this->checks()])
            ->layout($forced ? 'layouts.auth' : 'layouts.app', [
                'title' => $forced ? 'Set your password' : 'Change password',
                'crumbs' => [['Account'], ['Change password']],
            ]);
    }
}
