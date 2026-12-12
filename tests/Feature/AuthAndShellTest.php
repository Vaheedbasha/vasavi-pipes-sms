<?php

namespace Tests\Feature;

use App\Livewire\Auth\ChangePassword;
use App\Livewire\Auth\Login;
use App\Livewire\Shell\NotificationBell;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\Navigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/** Milestone 1: sign-in, forced password change, application shell and role-aware navigation. */
class AuthAndShellTest extends TestCase
{
    use RefreshDatabase;

    // ---------- Sign in ----------

    public function test_sign_in_page_is_public_and_signed_in_users_are_sent_home(): void
    {
        $this->get(route('sms.login'))->assertOk()->assertSee('Sign in')->assertSee('Forgot password?')->assertSee('Keep me signed in');
        $this->get(route('sms.forgot-password'))->assertOk()->assertSee('Send reset link');

        $this->actingAs(User::factory()->create())->get(route('sms.login'))->assertRedirect(route('sms.home'));
    }

    public function test_valid_credentials_sign_the_user_in_and_are_audited(): void
    {
        $user = User::factory()->create(['email' => 'op@example.test']);

        Livewire::test(Login::class)
            ->set('email', 'op@example.test')->set('password', 'password')
            ->call('authenticate')
            ->assertRedirect(route('sms.home'));

        $this->assertAuthenticatedAs($user);
        $this->assertTrue(AuditLog::where('action', 'auth.login')->where('actor_id', $user->id)->exists());
    }

    public function test_wrong_password_shows_a_generic_message_and_audits_without_the_password(): void
    {
        User::factory()->create(['email' => 'op@example.test']);

        Livewire::test(Login::class)
            ->set('email', 'op@example.test')->set('password', 'not-the-password')
            ->call('authenticate')
            ->assertSet('error', 'Email or password is incorrect. Try again.')
            ->assertSet('password', '');

        $this->assertGuest();
        $failed = AuditLog::where('action', 'auth.login_failed')->latest('id')->first();
        $this->assertNotNull($failed);
        $this->assertStringNotContainsString('not-the-password', json_encode($failed->toArray()));
    }

    public function test_disabled_account_gets_the_same_message_as_a_wrong_password(): void
    {
        User::factory()->disabled()->create(['email' => 'off@example.test']);

        Livewire::test(Login::class)
            ->set('email', 'off@example.test')->set('password', 'password')
            ->call('authenticate')
            ->assertSet('error', 'Email or password is incorrect. Try again.');

        $this->assertGuest();
    }

    public function test_sign_in_is_rate_limited_after_five_failures(): void
    {
        User::factory()->create(['email' => 'op@example.test']);
        $component = Livewire::test(Login::class)->set('email', 'op@example.test');

        for ($i = 0; $i < 5; $i++) {
            $component->set('password', 'wrong-'.$i)->call('authenticate');
        }

        $component->set('password', 'password')->call('authenticate');

        $this->assertGuest();
        $this->assertStringStartsWith('Too many attempts.', $component->get('error'));

        RateLimiter::clear('login:account:op@example.test');
        RateLimiter::clear('login:account-window:op@example.test');
        RateLimiter::clear('login:address:127.0.0.1');
    }

    public function test_changing_the_forwarded_address_does_not_reset_the_account_lock(): void
    {
        $user = User::factory()->create(['email' => 'op@example.test']);

        // Nine failures, each claiming to come from a different address (spoofed X-Forwarded-For).
        for ($i = 1; $i <= 9; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.'.$i])
                ->withHeader('X-Forwarded-For', '203.0.113.'.$i);
            $component = Livewire::test(Login::class)->set('email', 'op@example.test')->set('password', 'wrong-'.$i)->call('authenticate');
        }

        // The account is locked from the sixth failure on, so even the correct password is refused now.
        $component = Livewire::test(Login::class)->set('email', 'OP@example.test')->set('password', 'password')->call('authenticate');
        $this->assertGuest();
        $this->assertStringStartsWith('Too many attempts.', $component->get('error'));
        $this->assertNotNull($user);
    }

    public function test_a_correct_password_clears_the_account_counters(): void
    {
        User::factory()->create(['email' => 'op@example.test']);

        for ($i = 0; $i < 3; $i++) {
            Livewire::test(Login::class)->set('email', 'op@example.test')->set('password', 'wrong')->call('authenticate');
        }
        Livewire::test(Login::class)->set('email', 'op@example.test')->set('password', 'password')->call('authenticate')->assertRedirect(route('sms.home'));

        $this->assertSame(0, RateLimiter::attempts('login:account:op@example.test'));
    }

    public function test_sign_in_requires_both_fields(): void
    {
        Livewire::test(Login::class)->call('authenticate')->assertHasErrors(['email', 'password']);
    }

    public function test_sign_out_ends_the_session_and_is_audited(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('sms.logout'))->assertRedirect(route('sms.login'));

        $this->assertGuest();
        $this->assertTrue(AuditLog::where('action', 'auth.logout')->where('actor_id', $user->id)->exists());
    }

    // ---------- Forced password change ----------

    private function withTemporaryPassword(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['must_change_password' => true])->save();

        return $user;
    }

    public function test_temporary_password_confines_the_user_to_the_password_page(): void
    {
        $user = $this->withTemporaryPassword();

        $this->actingAs($user)->get(route('sms.home'))->assertRedirect(route('sms.password'));
        $this->actingAs($user)->get(route('sms.password'))->assertOk()
            ->assertSee('Set your own password')->assertSee('temporary password')
            ->assertDontSee('Current password')->assertDontSee('Search or jump to');
    }

    public function test_forced_change_accepts_a_strong_password_and_releases_the_user(): void
    {
        $user = $this->withTemporaryPassword();

        Livewire::actingAs($user)->test(ChangePassword::class)
            ->set('password', 'Brand-new-pass-2026')->set('password_confirmation', 'Brand-new-pass-2026')
            ->call('save')
            ->assertRedirect(route('sms.home'));

        $user->refresh();
        $this->assertFalse($user->must_change_password);
        $this->assertTrue(Hash::check('Brand-new-pass-2026', $user->password));
        $this->assertTrue(AuditLog::where('action', 'user.password_changed')->where('actor_id', $user->id)->exists());
        $this->actingAs($user)->get(route('sms.home'))->assertOk();
    }

    public function test_new_password_must_be_strong_confirmed_and_different(): void
    {
        $user = $this->withTemporaryPassword();
        $page = Livewire::actingAs($user)->test(ChangePassword::class);

        $page->set('password', 'short1')->set('password_confirmation', 'short1')->call('save')->assertHasErrors('password');
        $page->set('password', 'onlylettersnonumbers')->set('password_confirmation', 'onlylettersnonumbers')->call('save')->assertHasErrors('password');
        $page->set('password', 'Brand-new-pass-2026')->set('password_confirmation', 'something-else-2026')->call('save')->assertHasErrors('password');
        $page->set('password', 'password')->set('password_confirmation', 'password')->call('save')->assertHasErrors('password');

        $this->assertTrue($user->fresh()->must_change_password);
    }

    public function test_the_same_password_is_rejected(): void
    {
        $user = $this->withTemporaryPassword();
        $user->forceFill(['password' => 'Current-pass-2026'])->save();

        Livewire::actingAs($user)->test(ChangePassword::class)
            ->set('password', 'Current-pass-2026')->set('password_confirmation', 'Current-pass-2026')
            ->call('save')->assertHasErrors('password');
    }

    public function test_voluntary_change_inside_the_shell_requires_the_current_password(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('sms.password'))->assertOk()->assertSee('Current password')->assertSee('Search or jump to');

        Livewire::actingAs($user)->test(ChangePassword::class)
            ->set('current_password', 'wrong')->set('password', 'Brand-new-pass-2026')->set('password_confirmation', 'Brand-new-pass-2026')
            ->call('save')->assertHasErrors('current_password');

        Livewire::actingAs($user)->test(ChangePassword::class)
            ->set('current_password', 'password')->set('password', 'Brand-new-pass-2026')->set('password_confirmation', 'Brand-new-pass-2026')
            ->call('save')->assertHasNoErrors()->assertRedirect(route('sms.home'));

        $this->assertTrue(Hash::check('Brand-new-pass-2026', $user->fresh()->password));
    }

    public function test_password_checklist_reflects_what_has_been_typed(): void
    {
        $page = Livewire::actingAs(User::factory()->create())->test(ChangePassword::class);

        $this->assertSame(['length' => false, 'letters' => false, 'numbers' => false], $page->instance()->checks());

        $page->set('password', 'abcdefghijkl1');
        $this->assertSame(['length' => true, 'letters' => true, 'numbers' => true], $page->instance()->checks());
    }

    // ---------- Shell and role-aware navigation ----------

    public function test_admin_shell_shows_account_menu_search_bell_and_admin_navigation(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Vaheed Basha']);

        $this->actingAs($admin)->get(route('sms.home'))
            ->assertOk()
            ->assertSee('Vaheed Basha')->assertSee('Admin')
            ->assertSee('Search or jump to')->assertSee('Notifications')->assertSee('Sign out')
            ->assertSee('Administration &amp; Control', false)->assertSee('Audit Trail')->assertSee('Settings')
            ->assertSee('Units of Measure')->assertDontSee('Cost Centre');
    }

    public function test_stores_operator_never_sees_admin_navigation(): void
    {
        $operator = User::factory()->create();

        $response = $this->actingAs($operator)->get(route('sms.home'))->assertOk();

        foreach (['Administration &amp; Control', 'Audit Trail', 'Recycle Bin', 'Units of Measure'] as $hidden) {
            $response->assertDontSee($hidden, false);
        }
        foreach (['Inward', 'Outward', 'Stock Ledger', 'Items', 'Stock Analysis'] as $shown) {
            $response->assertSee($shown);
        }
    }

    public function test_navigation_is_filtered_by_policy_per_role(): void
    {
        $adminLabels = collect(Navigation::flat(User::factory()->admin()->create()))->pluck('label');
        $operatorLabels = collect(Navigation::flat(User::factory()->create()))->pluck('label');

        $this->assertTrue($adminLabels->contains('Users'));
        $this->assertTrue($adminLabels->contains('Settings'));
        $this->assertFalse($operatorLabels->contains('Users'));
        $this->assertFalse($operatorLabels->contains('Settings'));
        $this->assertTrue($operatorLabels->contains('Consumption Analysis'));
        $this->assertTrue($operatorLabels->contains('Outward'));
    }

    public function test_sidebar_entries_point_into_the_application(): void
    {
        $items = collect(Navigation::flat(User::factory()->admin()->create()))->keyBy('label');

        $this->assertStringEndsWith('/app', $items['Dashboard']['url']);
        // Every sidebar entry points into the application.
        $this->assertStringEndsWith('/app/stock/inward', $items['Inward']['url']);
        $this->assertStringEndsWith('/app/reports/consumption', $items['Consumption Analysis']['url']);
        $this->assertStringEndsWith('/app/reports/stock', $items['Stock Analysis']['url']);
    }

    public function test_the_current_page_is_marked_in_the_sidebar(): void
    {
        $this->actingAs(User::factory()->create())->get(route('sms.home'))->assertSee('aria-current="page"', false);
    }

    public function test_shell_pages_set_title_and_breadcrumbs(): void
    {
        $this->actingAs(User::factory()->create())->get(route('sms.password'))
            ->assertSee('<title>Change password · Vasavi Pipes SMS</title>', false)
            ->assertSee('Breadcrumb', false)->assertSee('Account');
    }

    // ---------- Notification bell ----------

    private function notify(User $user, array $data): DatabaseNotification
    {
        return $user->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => 'App\Notifications\InAppNotification',
            'data' => $data,
        ]);
    }

    public function test_bell_lists_only_the_users_own_unread_notifications(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $this->notify($me, ['title' => 'Mine one']);
        $this->notify($other, ['title' => 'Not mine']);

        Livewire::actingAs($me)->test(NotificationBell::class)
            ->assertSee('Mine one')->assertDontSee('Not mine');
    }

    public function test_opening_a_notification_marks_it_read_and_follows_a_same_site_link(): void
    {
        $me = User::factory()->create();
        $n = $this->notify($me, ['title' => 'Approve item', 'actions' => [['url' => '/admin/items']]]);

        Livewire::actingAs($me)->test(NotificationBell::class)->call('open', $n->id)->assertRedirect('/app/masters/items');

        $this->assertNotNull($n->fresh()->read_at);
    }

    public function test_notifications_stored_for_the_application_link_straight_to_it(): void
    {
        $me = User::factory()->create();
        $n = $this->notify($me, ['title' => 'Low stock', 'actions' => [['url' => '/app/masters/items?filters[stock]=low']]]);

        Livewire::actingAs($me)->test(NotificationBell::class)->call('open', $n->id)->assertRedirect('/app/masters/items?filters[stock]=low');
    }

    public function test_bell_never_follows_an_off_site_link_and_cannot_open_someone_elses_notification(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $offsite = $this->notify($me, ['title' => 'Offsite', 'actions' => [['url' => 'https://evil.example/phish']]]);
        $protocolRelative = $this->notify($me, ['title' => 'Proto', 'actions' => [['url' => '//evil.example/x']]]);
        $theirs = $this->notify($other, ['title' => 'Theirs', 'actions' => [['url' => '/admin/items']]]);

        $bell = Livewire::actingAs($me)->test(NotificationBell::class);
        $bell->call('open', $offsite->id)->assertNoRedirect();
        $bell->call('open', $protocolRelative->id)->assertNoRedirect();
        $bell->call('open', $theirs->id)->assertNoRedirect();

        $this->assertNull($theirs->fresh()->read_at);
    }

    public function test_mark_all_read_only_affects_the_current_user(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $mine = $this->notify($me, ['title' => 'A']);
        $theirs = $this->notify($other, ['title' => 'B']);

        Livewire::actingAs($me)->test(NotificationBell::class)->call('markAllRead');

        $this->assertNotNull($mine->fresh()->read_at);
        $this->assertNull($theirs->fresh()->read_at);
    }
}
