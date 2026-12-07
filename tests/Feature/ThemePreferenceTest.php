<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The light/dark choice is saved on the account so it follows the user to any browser. */
class ThemePreferenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_saves_their_own_theme_only(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($me)->postJson(route('sms.theme'), ['theme' => 'dark'])->assertOk()->assertJson(['theme' => 'dark']);

        $this->assertSame('dark', $me->fresh()->theme);
        $this->assertNull($other->fresh()->theme);
    }

    public function test_only_light_or_dark_is_accepted(): void
    {
        $me = User::factory()->create();

        $this->actingAs($me)->postJson(route('sms.theme'), ['theme' => 'purple'])->assertUnprocessable();
        $this->actingAs($me)->postJson(route('sms.theme'), [])->assertUnprocessable();

        $this->assertNull($me->fresh()->theme);
    }

    public function test_guests_cannot_save_a_theme(): void
    {
        $this->postJson(route('sms.theme'), ['theme' => 'dark'])->assertUnauthorized();
    }

    public function test_the_saved_theme_is_applied_when_the_page_loads(): void
    {
        $me = User::factory()->create();
        $me->forceFill(['theme' => 'dark'])->save();

        $this->actingAs($me)->get(route('sms.home'))->assertSee("localStorage.setItem('dark-theme', saved)", false)->assertSee('var saved = "dark"', false);
    }

    public function test_the_theme_is_not_mass_assignable(): void
    {
        $user = User::create(['name' => 'X', 'email' => 'x@example.test', 'password' => 'secret-password-123', 'theme' => 'dark']);

        $this->assertNull($user->fresh()->theme);
    }
}
