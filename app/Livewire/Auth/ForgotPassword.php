<?php

namespace App\Livewire\Auth;

use App\Mail\SystemNotice;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Throwable;

use function Illuminate\Support\defer;

/**
 * Asks for a password reset link. The answer is the same whether or not the address has an account, and the work
 * happens after the response is sent, so neither the wording nor the timing reveals which addresses exist.
 */
#[Layout('layouts.auth')]
#[Title('Forgot password')]
class ForgotPassword extends Component
{
    public string $email = '';

    public bool $sent = false;

    public ?string $error = null;

    public function send(): void
    {
        $this->error = null;
        $this->validate(
            ['email' => ['required', 'email']],
            ['email.required' => 'Enter your email.', 'email.email' => 'Enter a valid email address.'],
        );

        $limits = [
            ['forgot:account:'.Str::transliterate(Str::lower(trim($this->email))), 3],
            ['forgot:address:'.request()->ip(), 10],
        ];
        foreach ($limits as [$key, $max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                $this->error = 'Too many requests. Try again in '.(int) ceil(RateLimiter::availableIn($key) / 60).' minutes.';

                return;
            }
        }
        foreach ($limits as [$key]) {
            RateLimiter::hit($key, 900);
        }

        $email = trim($this->email);
        defer(function () use ($email) {
            try {
                Password::sendResetLink(['email' => $email, 'is_active' => true], fn (User $user, string $token) => self::mail($user, $token));
            } catch (Throwable $e) {
                Log::warning('Password reset email failed: '.$e->getMessage());
            }
        });

        $this->sent = true;
    }

    /** The link is built from APP_URL, never from the request, so a forged Host header cannot redirect it. */
    private static function mail(User $user, string $token): void
    {
        $link = rtrim((string) config('app.url'), '/').'/app/reset-password/'.$token.'?email='.urlencode($user->email);

        Mail::to($user->email)->send(new SystemNotice(
            'Reset your password',
            'Use the button below within '.config('auth.passwords.users.expire').' minutes. If you did not ask for this, ignore this email.',
            $link,
            action: 'Choose a new password',
        ));

        AuditLogger::record('user.password_reset_requested', $user, actor: $user);
    }

    public function render(): View
    {
        return view('livewire.auth.forgot-password');
    }
}
