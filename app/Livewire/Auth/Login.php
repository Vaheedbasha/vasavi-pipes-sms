<?php

namespace App\Livewire\Auth;

use App\Enums\Role;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Sign in to the new application. Disabled accounts and wrong credentials get the same message. */
#[Layout('layouts.auth')]
#[Title('Sign in')]
class Login extends Component
{
    public string $email = '';

    public string $password = '';

    public ?string $error = null;

    public function authenticate(): ?RedirectResponse
    {
        $this->error = null;

        $this->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ], [
            'email.required' => 'Enter your email.',
            'email.email' => 'Enter a valid email address.',
            'password.required' => 'Enter your password.',
        ]);

        $key = Str::transliterate(Str::lower($this->email).'|'.request()->ip());

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->error = 'Too many attempts. Try again in '.RateLimiter::availableIn($key).' seconds.';

            return null;
        }

        // `is_active` in the credentials makes a disabled account indistinguishable from a wrong password.
        $ok = Auth::guard('web')->attempt(['email' => $this->email, 'password' => $this->password, 'is_active' => true]);

        if ($ok && ! (Auth::user()->role instanceof Role)) {
            Auth::guard('web')->logout();
            $ok = false;
        }

        if (! $ok) {
            RateLimiter::hit($key, 60);
            $this->reset('password');
            $this->error = 'Email or password is incorrect. Try again.';

            return null;
        }

        RateLimiter::clear($key);
        session()->regenerate();

        return redirect()->intended(route('sms.home'));
    }

    public function render(): View
    {
        return view('livewire.auth.login');
    }
}
