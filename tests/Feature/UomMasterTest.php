<?php

namespace Tests\Feature;

use App\Models\Uom;
use Database\Seeders\UomSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    public function test_only_active_uoms_are_selectable(): void
    {
        Uom::create(['name' => 'Nos']);
        $off = Uom::create(['name' => 'Old']);
        $off->forceFill(['is_active' => false])->save();

        $this->assertSame(['Nos'], Uom::selectable()->pluck('name')->all());
    }
}
