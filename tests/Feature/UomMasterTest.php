<?php

namespace Tests\Feature;

use App\Filament\Resources\Uoms\Pages\ManageUoms;
use App\Models\Uom;
use App\Models\User;
use Database\Seeders\UomSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class UomMasterTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_creates_initial_uoms_and_is_idempotent(): void
    {
        $this->seed(UomSeeder::class);
        $this->seed(UomSeeder::class);

        $this->assertSame(10, Uom::count());
        $this->assertTrue(Uom::where('name', 'Kg')->exists());
    }

    public function test_admin_can_create_uom_and_it_is_audited(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(ManageUoms::class)
            ->callAction('create', ['name' => 'Drum', 'is_active' => true])
            ->assertHasNoActionErrors();

        $this->assertDatabaseHas('uoms', ['name' => 'Drum']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'uom.created']);
    }

    public function test_duplicate_uom_is_rejected_case_insensitively(): void
    {
        Uom::create(['name' => 'Kg']);
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(ManageUoms::class)
            ->callAction('create', ['name' => 'KG', 'is_active' => true])
            ->assertHasActionErrors(['name']);

        $this->expectException(QueryException::class);
        Uom::create(['name' => 'kg']);
    }

    public function test_stores_operator_cannot_manage_uom_master(): void
    {
        $this->actingAs(User::factory()->create())->get('/admin/uoms')->assertForbidden();
    }

    public function test_only_active_uoms_are_selectable(): void
    {
        Uom::create(['name' => 'Nos']);
        $off = Uom::create(['name' => 'Old']);
        $off->forceFill(['is_active' => false])->save();

        $this->assertSame(['Nos'], Uom::selectable()->pluck('name')->all());
    }
}
