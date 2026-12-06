<?php

namespace Tests\Feature;

use App\Filament\Resources\Departments\Pages\ManageDepartments;
use App\Filament\Resources\Machines\Pages\ManageMachines;
use App\Models\Department;
use App\Models\Machine;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\TestCase;

class DepartmentMachineTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_creates_department_with_generated_code_and_audit(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(ManageDepartments::class)->callAction('create', ['name' => 'Production'])->assertHasNoActionErrors();

        $department = Department::firstWhere('name', 'Production');
        $this->assertMatchesRegularExpression('/^DEP-\d{4}$/', $department->code);
        $this->assertTrue($department->is_active);
        $this->assertDatabaseHas('audit_logs', ['action' => 'department.created']);
    }

    public function test_duplicate_department_name_is_rejected(): void
    {
        Department::create(['name' => 'Stores']);
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(ManageDepartments::class)->callAction('create', ['name' => 'stores'])->assertHasActionErrors(['name']);
    }

    public function test_operator_cannot_access_department_or_machine_masters(): void
    {
        $operator = User::factory()->create();

        $this->actingAs($operator)->get('/admin/departments')->assertForbidden();
        $this->actingAs($operator)->get('/admin/machines')->assertForbidden();
    }

    public function test_machine_can_be_shared_by_multiple_departments(): void
    {
        $a = Department::create(['name' => 'Extrusion']);
        $b = Department::create(['name' => 'Maintenance']);
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(ManageMachines::class)
            ->callAction('create', ['name' => 'Compressor 1', 'departments' => [$a->id, $b->id]])
            ->assertHasNoActionErrors();

        $machine = Machine::firstWhere('name', 'Compressor 1');
        $this->assertMatchesRegularExpression('/^MAC-\d{4}$/', $machine->code);
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $machine->departments()->pluck('departments.id')->all());
        $this->assertDatabaseHas('audit_logs', ['action' => 'machine.departments_changed']);
    }

    public function test_machine_requires_at_least_one_department(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(ManageMachines::class)
            ->callAction('create', ['name' => 'Lonely', 'departments' => []])
            ->assertHasActionErrors(['departments']);

        $machine = Machine::create(['name' => 'Direct']);
        $this->expectException(InvalidArgumentException::class);
        $machine->syncDepartments([]);
    }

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
