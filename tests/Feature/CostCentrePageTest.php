<?php

namespace Tests\Feature;

use App\Filament\Pages\CostCentreConsumption;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CostCentrePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_open_and_change_the_view(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(CostCentreConsumption::class)
            ->assertSuccessful()
            ->assertSee('Net consumption')
            ->set('filters.group_by', 'item')
            ->assertSuccessful()
            ->set('filters.group_by', 'month')
            ->assertSuccessful();
    }

    public function test_operator_cannot_reach_the_page_or_see_it_in_navigation(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/admin/cost-centre/consumption')->assertForbidden();
        $this->assertFalse(CostCentreConsumption::canAccess());
        $this->assertFalse(CostCentreConsumption::shouldRegisterNavigation());
    }
}
