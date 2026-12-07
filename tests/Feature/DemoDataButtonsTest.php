<?php

namespace Tests\Feature;

use App\Filament\Pages\SystemSettings;
use App\Models\Category;
use App\Models\Item;
use App\Models\User;
use App\Services\DemoDataManager;
use Database\Seeders\UomSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class DemoDataButtonsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $this->seed(UomSeeder::class);
        Storage::fake('local');
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        return $admin;
    }

    public function test_admin_loads_and_deletes_demo_data_from_the_settings_page(): void
    {
        $this->admin();

        Livewire::test(SystemSettings::class)
            ->assertActionEnabled('loadDemo')
            ->assertActionDisabled('deleteDemo')
            ->callAction('loadDemo', ['extended' => false])
            ->assertNotified('Demo data loaded');
        $this->assertGreaterThan(10, Item::count());

        Livewire::test(SystemSettings::class)
            ->assertActionDisabled('loadDemo')
            ->assertActionEnabled('deleteDemo')
            ->callAction('deleteDemo', ['confirm' => 'wrong text'])
            ->assertHasActionErrors(['confirm']);
        $this->assertGreaterThan(10, Item::count(), 'wrong confirmation text deletes nothing');

        Livewire::test(SystemSettings::class)
            ->callAction('deleteDemo', ['confirm' => 'DELETE DEMO DATA'])
            ->assertNotified('Demo data deleted');
        $this->assertSame(0, Item::count());
    }

    public function test_delete_button_is_disabled_after_real_data_is_added(): void
    {
        $admin = $this->admin();
        DemoDataManager::load($admin, false);
        $this->travel(5)->minutes();
        Category::query()->create(['name' => 'Real category', 'status' => 'approved']);

        Livewire::test(SystemSettings::class)->assertActionDisabled('deleteDemo');
    }

    public function test_stores_operator_cannot_open_the_settings_page(): void
    {
        $this->seed(UomSeeder::class);
        $this->actingAs(User::factory()->create());

        $this->get('/admin/settings')->assertForbidden();
    }
}
