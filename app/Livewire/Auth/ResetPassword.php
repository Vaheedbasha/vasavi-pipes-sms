<?php

namespace App\Livewire\Auth;

use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use TallStackUi\Traits\Interactions;

/** Sets a new password from an emailed link, then signs every device out. */
#[Layout('layouts.auth')]
#[Title('Choose a new password')]
class ResetPassword extends Component
{
    use Interactions;

    #[Locked]
    public string $token = '';

    #[Locked]
    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    public ?string $error = null;

    public function mount(string $token): void
    {
        $this->token = $token;
        $this->email = (string) request()->query('email', '');
    }

    public function save(): ?RedirectResponse
    {
        $this->error = null;
        $this->validate(
            ['password' => ['required', 'confirmed', PasswordRule::min(12)->letters()->numbers()]],
            ['password.required' => 'Enter a new password.', 'password.confirmed' => 'The two passwords do not match.'],
        );

        $status = Password::reset([
            'email' => $this->email,
            'token' => $this->token,
            'password' => $this->password,
            'password_confirmation' => $this->password_confirmation,
            'is_active' => true,
        ], function (User $user, string $plain) {
            $user->forceFill(['password' => $plain, 'must_change_password' => false, 'remember_token' => Str::random(60)])->save();
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->getKey())->delete();
            AuditLogger::record('user.password_reset_by_email', $user, actor: $user);
        });

        if ($status !== Password::PASSWORD_RESET) {
            $this->error = 'This link has expired or was already used. Ask for a new one.';

            return null;
        }

        $this->toast()->success('Password changed', 'Sign in with your new password.')->flash()->send();

        return redirect()->route('sms.login');
    }

    public function render(): View
    {
        return view('livewire.auth.reset-password');
    }
}
