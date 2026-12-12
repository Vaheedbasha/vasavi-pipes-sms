<?php

namespace Tests\Feature;

use App\Livewire\Auth\ForgotPassword;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\ResetPassword;
use App\Mail\SystemNotice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Livewire\Livewire;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_an_active_account_is_emailed_and_the_answer_is_the_same(): void
    {
        $this->withoutDefer();
        Mail::fake();
        config(['app.url' => 'https://sms.example.test']);
        $user = User::factory()->create();
        $disabled = User::factory()->create(['is_active' => false]);

        foreach ([$user->email, $disabled->email, 'nobody@example.test'] as $email) {
            Livewire::test(ForgotPassword::class)->set('email', $email)->call('send')->assertSet('sent', true);
        }

        Mail::assertSent(SystemNotice::class, 1);
        Mail::assertSent(SystemNotice::class, fn (SystemNotice $mail) => $mail->hasTo($user->email)
            && str_starts_with($mail->path, 'https://sms.example.test/app/reset-password/'));
    }

    public function test_requests_are_limited(): void
    {
        $this->withoutDefer();
        Mail::fake();

        $page = Livewire::test(ForgotPassword::class)->set('email', 'nobody@example.test');
        foreach (range(1, 3) as $n) {
            $page->call('send');
        }

        $page->set('sent', false)->call('send')->assertSet('sent', false)->assertSee('Too many requests');
    }

    public function test_the_link_sets_a_new_password_once(): void
    {
        $user = User::factory()->create(['must_change_password' => true]);
        $token = Password::createToken($user);
        $page = fn () => Livewire::withQueryParams(['email' => $user->email])->test(ResetPassword::class, ['token' => $token])
            ->set('password', 'brand-new-secret-42')->set('password_confirmation', 'brand-new-secret-42')->call('save');

        $page()->assertRedirect(route('sms.login'));
        $user->refresh();
        $this->assertTrue(Hash::check('brand-new-secret-42', $user->password));
        $this->assertFalse($user->must_change_password);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.password_reset_by_email']);

        $page()->assertSee('expired or was already used');
    }

    public function test_the_link_is_refused_for_a_disabled_account_or_after_it_expires(): void
    {
        $user = User::factory()->create();
        $token = Password::createToken($user);
        $page = fn () => Livewire::withQueryParams(['email' => $user->email])->test(ResetPassword::class, ['token' => $token])
            ->set('password', 'brand-new-secret-42')->set('password_confirmation', 'brand-new-secret-42')->call('save');

        $user->forceFill(['is_active' => false])->save();
        $page()->assertSee('expired or was already used');

        $user->forceFill(['is_active' => true])->save();
        $this->travel(31)->minutes();
        $page()->assertSee('expired or was already used');
    }

    public function test_keep_me_signed_in_sets_the_cookie_only_when_ticked(): void
    {
        $user = User::factory()->create(['password' => 'brand-new-secret-42']);
        $signIn = fn (bool $remember) => Livewire::test(Login::class)->set('email', $user->email)
            ->set('password', 'brand-new-secret-42')->set('remember', $remember)->call('authenticate');

        $signIn(false);
        $this->assertFalse(cookie()->hasQueued(Auth::guard('web')->getRecallerName()));
        Auth::logout();

        $signIn(true);
        $this->assertTrue(cookie()->hasQueued(Auth::guard('web')->getRecallerName()));
    }

    public function test_a_long_lockout_is_shown_in_minutes(): void
    {
        $page = Livewire::test(Login::class)->set('email', 'nobody@example.test');
        foreach (range(1, 20) as $n) {
            if ($n % 5 === 1 && $n > 1) {
                $this->travel(61)->seconds();
            }
            $page->set('password', 'wrong')->call('authenticate');
        }

        $page->set('password', 'wrong')->call('authenticate')->assertSee('minutes');
    }
}
