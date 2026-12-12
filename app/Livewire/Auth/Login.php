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

    public bool $remember = false;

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

        $limits = $this->limits();

        // Locked if ANY limit is exhausted; the message shows the longest wait.
        $wait = 0;
        foreach ($limits as [$key, $max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                $wait = max($wait, RateLimiter::availableIn($key));
            }
        }

        if ($wait > 0) {
            $this->error = 'Too many attempts. Try again in '.($wait > 60 ? (int) ceil($wait / 60).' minutes.' : $wait.' seconds.');

            return null;
        }

        // `is_active` in the credentials makes a disabled account indistinguishable from a wrong password.
        // "Keep me signed in" lasts 30 days. Signing out, disabling the account or changing the password ends it.
        Auth::guard('web')->setRememberDuration(60 * 24 * 30);
        $ok = Auth::guard('web')->attempt(['email' => $this->email, 'password' => $this->password, 'is_active' => true], $this->remember);

        if ($ok && ! (Auth::user()->role instanceof Role)) {
            Auth::guard('web')->logout();
            $ok = false;
        }

        if (! $ok) {
            foreach ($limits as [$key, , $decay]) {
                RateLimiter::hit($key, $decay);
            }
            $this->reset('password');
            $this->error = 'Email or password is incorrect. Try again.';

            return null;
        }

        // A correct password clears the per-account counters (the per-address one keeps counting).
        foreach (array_slice($limits, 0, 2) as [$key]) {
            RateLimiter::clear($key);
        }
        session()->regenerate();

        return redirect()->intended(route('sms.home'));
    }

    /**
     * Sign-in limits as [key, max failures, window in seconds]. The two per-account limits deliberately ignore the
     * client address: it can be spoofed with forwarding headers, so keying only on it let an attacker rotate
     * addresses and guess one account's password without limit. The per-address limit slows one source that sprays
     * many accounts.
     */
    private function limits(): array
    {
        $account = Str::transliterate(Str::lower(trim($this->email)));

        return [
            ['login:account:'.$account, 5, 60],
            ['login:account-window:'.$account, 20, 900],
            ['login:address:'.request()->ip(), 30, 300],
        ];
    }

    public function render(): View
    {
        return view('livewire.auth.login');
    }
}
