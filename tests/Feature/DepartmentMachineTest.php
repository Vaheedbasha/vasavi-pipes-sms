<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Machine;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class DepartmentMachineTest extends TestCase
{
    use RefreshDatabase;

    public function test_machine_cannot_be_linked_to_inactive_or_unknown_department(): void
    {
        $off = Department::create(['name' => 'Closed']);
        $off->setActive(false);
        $machine = Machine::create(['name' => 'M1']);

        $this->expectException(InvalidArgumentException::class);
        $machine->syncDepartments([$off->id]);
    }

    public function test_for_department_scope_returns_only_associated_active_machines(): void
    {
        $dept = Department::create(['name' => 'Extrusion']);
        $other = Department::create(['name' => 'Packing']);

        $linked = Machine::create(['name' => 'Extruder']);
        $linked->syncDepartments([$dept->id]);
        $elsewhere = Machine::create(['name' => 'Packer']);
        $elsewhere->syncDepartments([$other->id]);
        $inactive = Machine::create(['name' => 'Old extruder']);
        $inactive->syncDepartments([$dept->id]);
        $inactive->setActive(false);

        $this->assertSame(['Extruder'], Machine::forDepartment($dept)->pluck('name')->all());
        $this->assertTrue($linked->isAssociatedWith($dept));
        $this->assertFalse($linked->isAssociatedWith($other));
    }

    public function test_masters_are_deactivated_not_deleted_and_db_blocks_referenced_delete(): void
    {
        $admin = User::factory()->admin()->create();
        $dept = Department::create(['name' => 'Extrusion']);
        $machine = Machine::create(['name' => 'Extruder']);
        $machine->syncDepartments([$dept->id]);

        $this->assertFalse($admin->can('delete', $dept));
        $this->assertFalse($admin->can('delete', $machine));

        $this->expectException(QueryException::class);
        $dept->delete();
    }

    public function test_deactivated_department_is_not_selectable(): void
    {
        $dept = Department::create(['name' => 'Temp']);
        $dept->setActive(false);

        $this->assertSame(0, Department::selectable()->count());
    }
}
