<?php

namespace Tests\Feature;

use App\Enums\ApprovalStatus;
use App\Filament\Resources\Suppliers\Pages\ManageSuppliers;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SupplierMasterTest extends TestCase
{
    use RefreshDatabase;

    private function valid(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Sri Hydraulics',
            'contact_person' => 'R. Kumar',
            'phone' => '+91 98765 43210',
            'address' => 'Plot 4, Industrial Area, Hyderabad',
        ], $overrides);
    }

    public function test_admin_creates_approved_supplier_with_optional_email_and_gstin_blank(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(ManageSuppliers::class)->callAction('create', $this->valid())->assertHasNoActionErrors();

        $supplier = Supplier::firstWhere('name', 'Sri Hydraulics');
        $this->assertMatchesRegularExpression('/^SUP-\d{4}$/', $supplier->code);
        $this->assertSame(ApprovalStatus::Approved, $supplier->status);
        $this->assertNull($supplier->email);
        $this->assertNull($supplier->gstin);
    }

    public function test_contact_person_phone_and_address_are_required(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(ManageSuppliers::class)
            ->callAction('create', ['name' => 'X Traders', 'contact_person' => '', 'phone' => '', 'address' => ''])
            ->assertHasActionErrors(['contact_person' => 'required', 'phone' => 'required', 'address' => 'required']);
    }

    public function test_gstin_is_validated_normalised_and_unique(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(ManageSuppliers::class)
            ->callAction('create', $this->valid(['gstin' => 'BAD123']))
            ->assertHasActionErrors(['gstin']);

        Livewire::test(ManageSuppliers::class)
            ->callAction('create', $this->valid(['gstin' => '29abcde1234f1z5']))
            ->assertHasNoActionErrors();
        $this->assertSame('29ABCDE1234F1Z5', Supplier::first()->gstin);

        Livewire::test(ManageSuppliers::class)
            ->callAction('create', $this->valid(['name' => 'Other Co', 'gstin' => '29ABCDE1234F1Z5']))
            ->assertHasActionErrors(['gstin']);
    }

    public function test_invalid_email_and_phone_are_rejected(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(ManageSuppliers::class)
            ->callAction('create', $this->valid(['email' => 'not-an-email', 'phone' => 'abc']))
            ->assertHasActionErrors(['email', 'phone']);
    }

    public function test_operator_supplier_needs_admin_approval_before_it_is_selectable(): void
    {
        $operator = User::factory()->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($operator);
        Livewire::test(ManageSuppliers::class)->callAction('create', $this->valid())->assertHasNoActionErrors();
        $supplier = Supplier::first();
        $this->assertSame(ApprovalStatus::Draft, $supplier->status);
        $this->assertSame(0, Supplier::selectable()->count());

        Livewire::test(ManageSuppliers::class)->callTableAction('submit', $supplier);

        $this->actingAs($admin);
        Livewire::test(ManageSuppliers::class)->callTableAction('approve', $supplier);

        $this->assertSame(1, Supplier::selectable()->count());
        $this->assertSame($admin->id, $supplier->fresh()->decided_by);
    }

    public function test_operator_cannot_set_status_and_sees_only_approved_or_own(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();

        $this->actingAs($b);
        Livewire::test(ManageSuppliers::class)->callAction('create', $this->valid(['name' => 'B only']));
        $others = Supplier::firstWhere('name', 'B only');

        $this->actingAs($a);
        Livewire::test(ManageSuppliers::class)->callAction('create', $this->valid(['name' => 'A own', 'status' => 'approved']));
        $own = Supplier::firstWhere('name', 'A own');
        $this->assertSame(ApprovalStatus::Draft, $own->status);

        Livewire::test(ManageSuppliers::class)
            ->assertCanSeeTableRecords([$own])
            ->assertCanNotSeeTableRecords([$others]);
    }
}
