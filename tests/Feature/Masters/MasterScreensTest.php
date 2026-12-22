<?php

namespace Tests\Feature\Masters;

use App\Enums\ApprovalStatus;
use App\Livewire\Masters\Categories;
use App\Livewire\Masters\Departments;
use App\Livewire\Masters\Items;
use App\Livewire\Masters\Machines;
use App\Livewire\Masters\Suppliers;
use App\Livewire\Masters\Uoms;
use App\Models\Category;
use App\Models\Department;
use App\Models\InwardTransaction;
use App\Models\Item;
use App\Models\Machine;
use App\Models\Supplier;
use App\Models\Uom;
use App\Models\User;
use App\Services\InwardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MasterScreensTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $operator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
        $this->operator = User::factory()->create();
    }

    private function supplierData(array $o = []): array
    {
        return array_merge(['name' => 'Sri Traders', 'contact_person' => 'Ravi', 'phone' => '+91 98765 43210', 'email' => '', 'address' => 'Hyderabad', 'gstin' => ''], $o);
    }

    // ---- access ----

    public function test_admin_only_masters_are_forbidden_to_operators_and_open_for_admins(): void
    {
        foreach (['uoms', 'departments', 'machines'] as $name) {
            $this->actingAs($this->operator)->get(route("sms.masters.$name"))->assertForbidden();
            $this->actingAs($this->admin)->get(route("sms.masters.$name"))->assertOk();
        }

        foreach (['categories', 'suppliers', 'items'] as $name) {
            $this->actingAs($this->operator)->get(route("sms.masters.$name"))->assertOk();
            $this->actingAs($this->admin)->get(route("sms.masters.$name"))->assertOk();
        }

        auth()->logout();
        $this->get(route('sms.masters.items'))->assertRedirect(route('sms.login'));
    }

    // ---- UOM ----

    public function test_uom_create_validate_edit_and_deactivate(): void
    {
        Uom::create(['name' => 'Nos']);

        Livewire::actingAs($this->admin)->test(Uoms::class)
            ->call('openCreate')->set('name', '')->call('save')->assertHasErrors(['name'])
            ->set('name', 'nos')->call('save')->assertHasErrors(['name'])
            ->set('name', '  Kg  ')->call('save')->assertHasNoErrors();

        $kg = Uom::where('name', 'Kg')->firstOrFail();
        $this->assertTrue($kg->is_active);

        Livewire::actingAs($this->admin)->test(Uoms::class)
            ->call('openEdit', $kg->id)->assertSet('name', 'Kg')->set('name', 'Kgs')->call('save')->assertHasNoErrors()
            ->call('toggle', $kg->id);

        $this->assertSame('Kgs', $kg->fresh()->name);
        $this->assertFalse($kg->fresh()->is_active);
        $this->assertDatabaseHas('audit_logs', ['action' => 'uom.updated']);
    }

    // ---- Department ----

    public function test_department_create_edit_deactivate_and_unique_name(): void
    {
        Livewire::actingAs($this->admin)->test(Departments::class)
            ->call('openCreate')->set('name', 'Extrusion')->call('save')->assertHasNoErrors()
            ->call('openCreate')->set('name', 'extrusion')->call('save')->assertHasErrors(['name']);

        $dep = Department::firstWhere('name', 'Extrusion');
        $this->assertMatchesRegularExpression('/^DEP-\d+$/', $dep->code);

        Livewire::actingAs($this->admin)->test(Departments::class)->call('toggle', $dep->id);
        $this->assertFalse($dep->fresh()->is_active);
    }

    // ---- Machine ----

    public function test_machine_needs_a_department_and_links_several(): void
    {
        $a = Department::create(['name' => 'Extrusion']);
        $b = Department::create(['name' => 'Moulding']);
        $off = Department::create(['name' => 'Old']);
        $off->setActive(false);

        $c = Livewire::actingAs($this->admin)->test(Machines::class)
            ->call('openCreate')->set('name', 'Extruder 1')->set('departmentIds', [])->call('save')->assertHasErrors(['departmentIds'])
            ->set('departmentIds', [(string) $off->id])->call('save')->assertHasErrors(['departmentIds'])
            ->set('departmentIds', [(string) $a->id, (string) $b->id])->call('save')->assertHasNoErrors();

        $machine = Machine::firstWhere('name', 'Extruder 1');
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $machine->departments()->pluck('departments.id')->all());

        $c->call('openEdit', $machine->id)->assertSet('departmentIds', [(string) $a->id, (string) $b->id])
            ->set('departmentIds', [(string) $a->id])->call('save')->assertHasNoErrors();
        $this->assertSame([$a->id], $machine->departments()->pluck('departments.id')->all());
        $this->assertDatabaseHas('audit_logs', ['action' => 'machine.departments_changed']);
    }

    // ---- Category / approval workflow ----

    public function test_admin_created_category_is_approved_immediately(): void
    {
        Livewire::actingAs($this->admin)->test(Categories::class)
            ->call('openCreate')->set('name', 'Bearings')->set('description', 'All bearings')->call('save')->assertHasNoErrors();

        $cat = Category::firstWhere('name', 'Bearings');
        $this->assertSame(ApprovalStatus::Approved, $cat->status);
        $this->assertSame('All bearings', $cat->description);
    }

    public function test_operator_proposes_submits_and_admin_rejects_then_approves(): void
    {
        $c = Livewire::actingAs($this->operator)->test(Categories::class)
            ->call('openCreate')->set('name', 'Electrical')->call('save')->assertHasNoErrors();

        $cat = Category::firstWhere('name', 'Electrical');
        $this->assertSame(ApprovalStatus::Draft, $cat->status);

        $c->call('submit', $cat->id);
        $this->assertSame(ApprovalStatus::PendingApproval, $cat->fresh()->status);

        // An Operator can never approve or reject.
        Livewire::actingAs($this->operator)->test(Categories::class)->call('approve', $cat->id)->assertForbidden();
        Livewire::actingAs($this->operator)->test(Categories::class)->call('openReject', $cat->id)->assertForbidden();
        $this->assertSame(ApprovalStatus::PendingApproval, $cat->fresh()->status);

        Livewire::actingAs($this->admin)->test(Categories::class)
            ->call('openReject', $cat->id)->set('rejectReason', '')->call('saveReject')->assertHasErrors(['rejectReason'])
            ->set('rejectReason', 'Duplicate of Electricals')->call('saveReject')->assertHasNoErrors();

        $cat->refresh();
        $this->assertSame(ApprovalStatus::Rejected, $cat->status);
        $this->assertSame('Duplicate of Electricals', $cat->rejection_reason);

        // The Operator corrects it (allowed while Rejected), resubmits, and the Admin approves.
        Livewire::actingAs($this->operator)->test(Categories::class)
            ->call('openEdit', $cat->id)->set('name', 'Electrical items')->call('save')->assertHasNoErrors()
            ->call('submit', $cat->id);

        Livewire::actingAs($this->admin)->test(Categories::class)->call('approve', $cat->id);
        $this->assertSame(ApprovalStatus::Approved, $cat->fresh()->status);
        $this->assertSame($this->admin->id, $cat->fresh()->decided_by);
    }

    public function test_operator_sees_only_approved_and_own_records_and_cannot_touch_others(): void
    {
        $this->actingAs($this->admin);
        $approved = Category::create(['name' => 'Approved cat']);
        $other = User::factory()->create();
        $this->actingAs($other);
        $theirs = Category::create(['name' => 'Theirs']);
        $this->actingAs($this->operator);
        $mine = Category::create(['name' => 'Mine']);

        $c = Livewire::actingAs($this->operator)->test(Categories::class);
        $names = $c->viewData('rows')->pluck('name')->all();
        $this->assertContains('Approved cat', $names);
        $this->assertContains('Mine', $names);
        $this->assertNotContains('Theirs', $names);

        Livewire::actingAs($this->operator)->test(Categories::class)->call('openEdit', $theirs->id)->assertNotFound();
        Livewire::actingAs($this->operator)->test(Categories::class)->call('openEdit', $approved->id)->assertForbidden();
        $this->assertTrue($mine->exists === true);
    }

    public function test_deactivate_and_activate_are_admin_only(): void
    {
        $this->actingAs($this->admin);
        $cat = Category::create(['name' => 'Cat']);

        Livewire::actingAs($this->operator)->test(Categories::class)->call('toggle', $cat->id)->assertForbidden();
        $this->assertTrue($cat->fresh()->is_active);

        Livewire::actingAs($this->admin)->test(Categories::class)->call('toggle', $cat->id);
        $this->assertFalse($cat->fresh()->is_active);
    }

    public function test_deactivate_is_not_offered_until_a_record_is_approved(): void
    {
        $this->actingAs($this->admin);
        $pending = Category::create(['name' => 'Waiting']);
        $pending->forceFill(['status' => ApprovalStatus::PendingApproval])->save();

        $this->assertFalse($this->admin->can('toggleActive', $pending));
        Livewire::actingAs($this->admin)->test(Categories::class)->call('toggle', $pending->id)->assertForbidden();

        $pending->forceFill(['status' => ApprovalStatus::Approved])->save();
        $this->assertTrue($this->admin->can('toggleActive', $pending->fresh()));
    }

    // ---- Supplier ----

    public function test_supplier_validation_gstin_phone_and_uniqueness(): void
    {
        $c = Livewire::actingAs($this->admin)->test(Suppliers::class)->call('openCreate');

        $c->set('name', 'Sri Traders')->set('contact_person', '')->set('phone', 'abc')->set('address', '')
            ->call('save')->assertHasErrors(['contact_person', 'phone', 'address']);

        foreach ($this->supplierData(['gstin' => '123']) as $k => $v) {
            $c->set($k, $v);
        }
        $c->call('save')->assertHasErrors(['gstin']);

        $c->set('gstin', '36aaaaa1234a1z5')->call('save')->assertHasNoErrors();

        $sup = Supplier::firstWhere('name', 'Sri Traders');
        $this->assertSame('36AAAAA1234A1Z5', $sup->gstin);
        $this->assertSame(ApprovalStatus::Approved, $sup->status);

        $c->call('openCreate');
        foreach ($this->supplierData(['name' => 'Other', 'gstin' => '36AAAAA1234A1Z5']) as $k => $v) {
            $c->set($k, $v);
        }
        $c->call('save')->assertHasErrors(['gstin']);
    }

    public function test_operator_supplier_starts_as_draft(): void
    {
        $c = Livewire::actingAs($this->operator)->test(Suppliers::class)->call('openCreate');
        foreach ($this->supplierData() as $k => $v) {
            $c->set($k, $v);
        }
        $c->call('save')->assertHasNoErrors();

        $this->assertSame(ApprovalStatus::Draft, Supplier::firstWhere('name', 'Sri Traders')->status);
    }

    // ---- Item ----

    public function test_item_create_uses_only_selectable_category_and_uom_and_unique_name_per_category(): void
    {
        $this->actingAs($this->admin);
        $cat = Category::create(['name' => 'Mech']);
        $uom = Uom::create(['name' => 'Nos']);
        $inactive = Uom::create(['name' => 'Old']);
        $inactive->setActive(false);

        $c = Livewire::actingAs($this->admin)->test(Items::class)->call('openCreate')
            ->set('name', 'Bearing')->set('category_id', (string) $cat->id)->set('uom_id', (string) $inactive->id)->set('min_stock', '2')->set('value_tag', 'medium')
            ->call('save')->assertHasErrors(['uom_id'])
            ->set('uom_id', (string) $uom->id)->set('min_stock', '-1')->call('save')->assertHasErrors(['min_stock'])
            ->set('min_stock', '5')->set('value_tag', 'medium')->call('save')->assertHasNoErrors();

        $item = Item::firstWhere('name', 'Bearing');
        $this->assertSame(ApprovalStatus::Approved, $item->status);
        $this->assertMatchesRegularExpression('/^ITM-\d+$/', $item->code);

        $c->call('openCreate')->set('name', 'bearing')->set('category_id', (string) $cat->id)->set('uom_id', (string) $uom->id)->set('min_stock', '0')->set('value_tag', 'medium')
            ->call('save')->assertHasErrors(['name']);
    }

    public function test_operator_cannot_pick_a_draft_category_for_an_item(): void
    {
        $this->actingAs($this->operator);
        $draft = Category::create(['name' => 'Draft cat']);
        $this->actingAs($this->admin);
        $uom = Uom::create(['name' => 'Nos']);

        Livewire::actingAs($this->operator)->test(Items::class)->call('openCreate')
            ->set('name', 'Thing')->set('category_id', (string) $draft->id)->set('uom_id', (string) $uom->id)->set('min_stock', '1')->set('value_tag', 'medium')
            ->call('save')->assertHasErrors(['category_id']);
    }

    public function test_item_uom_is_locked_once_stock_moves_and_operators_never_receive_costs(): void
    {
        $this->actingAs($this->admin);
        $cat = Category::create(['name' => 'Mech']);
        $nos = Uom::create(['name' => 'Nos']);
        $kg = Uom::create(['name' => 'Kg']);
        $item = Item::create(['name' => 'Bearing', 'category_id' => $cat->id, 'uom_id' => $nos->id, 'min_stock' => 1]);

        $supplier = Supplier::create(['name' => 'S1', 'contact_person' => 'R', 'phone' => '9876543210', 'address' => 'Hyd']);
        $inward = InwardTransaction::create(['supplier_id' => $supplier->id, 'invoice_number' => 'I1', 'invoice_date' => now()->toDateString(), 'transaction_date' => now()->toDateString()]);
        $inward->lines()->create(['item_id' => $item->id, 'quantity' => '10', 'line_total' => '1000']);
        InwardService::post($inward, $this->admin);

        Livewire::actingAs($this->admin)->test(Items::class)
            ->call('openEdit', $item->id)->assertSet('uomLocked', true)
            ->set('uom_id', (string) $kg->id)->set('min_stock', '3')->set('value_tag', 'medium')->call('save')->assertHasNoErrors();

        $item->refresh();
        $this->assertSame($nos->id, $item->uom_id);
        $this->assertSame('3.000', (string) $item->min_stock);

        $admin = Livewire::actingAs($this->admin)->test(Items::class);
        $this->assertSame('100.0000', number_format((float) $admin->viewData('rows')->first()->balance->wac, 4, '.', ''));

        $op = Livewire::actingAs($this->operator)->test(Items::class)->assertSee('Bearing')->assertDontSee('WAC')->assertDontSee('Stock value')->assertDontSee('₹');
        $balance = $op->viewData('rows')->first()->balance;
        $this->assertNull($balance->wac ?? null);
        $this->assertNull($balance->stock_value ?? null);
    }

    public function test_item_low_stock_filter_and_search_by_category(): void
    {
        $this->actingAs($this->admin);
        $cat = Category::create(['name' => 'Hydraulics']);
        $uom = Uom::create(['name' => 'Nos']);
        Item::create(['name' => 'Seal kit', 'category_id' => $cat->id, 'uom_id' => $uom->id, 'min_stock' => 2]);

        $c = Livewire::actingAs($this->admin)->test(Items::class)->set('search', 'Hydraulics');
        $this->assertSame(['Seal kit'], $c->viewData('rows')->pluck('name')->all());

        $c->set('search', '')->set('filters.stock', 'low');
        $this->assertSame(['Seal kit'], $c->viewData('rows')->pluck('name')->all(), 'An item with no stock yet counts as below its minimum');
    }
}
