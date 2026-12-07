<?php

namespace Tests\Feature;

use App\Livewire\StyleGuide;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Livewire\Livewire;
use Tests\TestCase;

class StyleGuideTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_sent_to_sign_in(): void
    {
        $this->get('/app/style-guide')->assertRedirect(route('sms.login'));
    }

    public function test_admin_sees_the_style_guide(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get('/app/style-guide')
            ->assertOk()
            ->assertSee('Style guide')
            ->assertSee('Colour tokens')
            ->assertSee('Data table')
            ->assertSee('INW-0042');
    }

    public function test_stores_operator_is_forbidden(): void
    {
        $this->actingAs(User::factory()->create())->get('/app/style-guide')->assertForbidden();
    }

    public function test_disabled_user_is_forbidden(): void
    {
        $this->actingAs(User::factory()->admin()->disabled()->create())->get('/app/style-guide')->assertForbidden();
    }

    public function test_user_with_a_temporary_password_is_sent_to_the_password_page(): void
    {
        $user = User::factory()->admin()->create();
        $user->forceFill(['must_change_password' => true])->save();

        $this->actingAs($user)->get('/app/style-guide')->assertRedirect(route('sms.password'));
    }

    public function test_toast_and_confirm_dialog_actions_run_on_the_server(): void
    {
        Livewire::actingAs(User::factory()->admin()->create())
            ->test(StyleGuide::class)
            ->call('showToast', 'success')->assertHasNoErrors()
            ->call('askConfirmation')->assertHasNoErrors()
            ->call('confirmed')->assertHasNoErrors();
    }

    public function test_status_badge_always_shows_text_not_just_colour(): void
    {
        foreach ([
            'draft' => 'Draft', 'pending_approval' => 'Pending approval', 'approved' => 'Approved', 'rejected' => 'Rejected',
            'posted' => 'Posted', 'reversed' => 'Reversed', 'active' => 'Active', 'disabled' => 'Disabled', 'low_stock' => 'Low stock',
        ] as $status => $label) {
            $html = Blade::render('<x-sms.status-badge :status="$s" />', ['s' => $status]);
            $this->assertStringContainsString($label, $html, $status);
            $this->assertStringContainsString('<svg', $html, "{$status} has an icon");
        }

        $this->assertStringContainsString('Some thing', Blade::render('<x-sms.status-badge status="some_thing" />'));
    }
}
