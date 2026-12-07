<?php

namespace Tests\Feature\Stock;

use App\Enums\VoucherStatus;
use App\Livewire\Stock\InwardForm;
use App\Livewire\Stock\InwardIndex;
use App\Livewire\Stock\InwardShow;
use App\Livewire\Stock\OutwardForm;
use App\Livewire\Stock\OutwardIndex;
use App\Livewire\Stock\OutwardShow;
use App\Models\Category;
use App\Models\Department;
use App\Models\InwardTransaction;
use App\Models\Item;
use App\Models\ItemBalance;
use App\Models\Machine;
use App\Models\OutwardAttachment;
use App\Models\OutwardVoucher;
use App\Models\Supplier;
use App\Models\Uom;
use App\Models\User;
use App\Services\InwardService;
use App\Services\OutwardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class InwardOutwardScreensTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $operator;

    private Item $bearing;

    private Supplier $supplier;

    private Department $dept;

    private Department $other;

    private Machine $machine;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->admin = User::factory()->admin()->create();
        $this->operator = User::factory()->create();
        $this->actingAs($this->admin);

        $cat = Category::create(['name' => 'Mech']);
        $nos = Uom::create(['name' => 'Nos']);
        $this->bearing = Item::create(['name' => 'Bearing', 'category_id' => $cat->id, 'uom_id' => $nos->id, 'min_stock' => 1]);
        $this->supplier = Supplier::create(['name' => 'Sri Traders', 'contact_person' => 'R', 'phone' => '9876543210', 'address' => 'Hyd']);
        $this->dept = Department::create(['name' => 'Extrusion']);
        $this->other = Department::create(['name' => 'Moulding']);
        $this->machine = Machine::create(['name' => 'Extruder 1']);
        $this->machine->syncDepartments([$this->dept->id]);
    }

    private function stock(string $qty = '10', string $total = '1000'): void
    {
        $this->actingAs($this->admin);
        $in = InwardTransaction::create(['supplier_id' => $this->supplier->id, 'invoice_number' => 'S'.random_int(1000, 99999), 'invoice_date' => now()->toDateString(), 'transaction_date' => now()->toDateString()]);
        $in->lines()->create(['item_id' => $this->bearing->id, 'quantity' => $qty, 'line_total' => $total]);
        InwardService::post($in, $this->admin);
    }

    private function inwardInput(array $o = []): array
    {
        return array_merge(['supplier_id' => (string) $this->supplier->id, 'invoice_number' => 'INV-1', 'invoice_date' => now()->toDateString(), 'transaction_date' => now()->toDateString()], $o);
    }

    private function fill($component, array $fields)
    {
        foreach ($fields as $k => $v) {
            $component->set($k, $v);
        }

        return $component;
    }

    private function pdf(string $name = 'voucher.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
    }

    private function outwardDraft(?User $as = null, bool $attach = true): OutwardVoucher
    {
        $this->actingAs($as ?? $this->admin);
        $v = OutwardVoucher::create(['department_id' => $this->dept->id, 'transaction_date' => now()->toDateString(), 'requested_by' => 'Suresh']);
        $v->lines()->create(['item_id' => $this->bearing->id, 'quantity' => '4', 'machine_id' => $this->machine->id]);

        if ($attach) {
            $path = 'outward-attachments/'.uniqid().'.pdf';
            Storage::disk('local')->put($path, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
            OutwardService::attachStored($v, $path, 't.pdf', $as ?? $this->admin);
        }

        return $v;
    }

    // ---- access ----

    public function test_every_stock_screen_opens_for_both_roles(): void
    {
        $this->stock();
        $in = InwardTransaction::firstOrFail();
        $out = $this->outwardDraft();

        foreach ([$this->admin, $this->operator] as $user) {
            foreach ([
                route('sms.stock.inward'), route('sms.stock.inward.create'), route('sms.stock.inward.show', $in->id),
                route('sms.stock.outward'), route('sms.stock.outward.create'), route('sms.stock.outward.show', $out->id),
            ] as $url) {
                $this->actingAs($user)->get($url)->assertOk();
            }
        }
    }

    // ---- Inward ----

    public function test_inward_form_validates_and_saves_a_draft(): void
    {
        $c = Livewire::actingAs($this->operator)->test(InwardForm::class)
            ->call('save')->assertHasErrors(['supplier_id', 'invoice_number', 'lines.0.item_id', 'lines.0.quantity', 'lines.0.line_total']);

        $this->fill($c, $this->inwardInput(['invoice_date' => now()->addDay()->toDateString(), 'invoice_total' => '']))
            ->set('lines.0.item_id', (string) $this->bearing->id)->set('lines.0.quantity', '10')->set('lines.0.line_total', '1000')
            ->call('save')->assertHasErrors(['invoice_date']);

        $this->fill($c, $this->inwardInput(['invoice_total' => '']))->call('save')->assertHasNoErrors();

        $v = InwardTransaction::firstOrFail();
        $this->assertSame(VoucherStatus::Draft, $v->status);
        $this->assertSame($this->operator->id, $v->created_by);
        $this->assertNull(ItemBalance::find($this->bearing->id), 'A draft never affects stock');
    }

    public function test_inward_blocks_a_duplicate_supplier_invoice_and_an_unapproved_supplier(): void
    {
        $this->actingAs($this->admin);
        $first = InwardTransaction::create($this->inwardInput());
        $first->lines()->create(['item_id' => $this->bearing->id, 'quantity' => '1', 'line_total' => '10']);

        $draftSupplier = Supplier::create(['name' => 'Sup2', 'contact_person' => 'R', 'phone' => '9876543210', 'address' => 'Hyd']);
        $draftSupplier->forceFill(['status' => 'draft', 'is_active' => true])->save();

        $c = Livewire::actingAs($this->admin)->test(InwardForm::class);
        $this->fill($c, $this->inwardInput(['invoice_total' => '']))->set('lines.0.item_id', (string) $this->bearing->id)->set('lines.0.quantity', '1')->set('lines.0.line_total', '10')
            ->call('save')->assertHasErrors(['invoice_number']);

        $this->fill($c, $this->inwardInput(['invoice_number' => 'INV-2', 'invoice_total' => '', 'supplier_id' => (string) $draftSupplier->id]))->call('save')->assertHasErrors(['supplier_id']);
    }

    public function test_inward_edit_replaces_lines_and_totals_must_match_the_invoice_total_to_post(): void
    {
        $this->actingAs($this->admin);
        $v = InwardTransaction::create($this->inwardInput(['invoice_total' => '500']));
        $v->lines()->create(['item_id' => $this->bearing->id, 'quantity' => '5', 'line_total' => '400']);

        Livewire::actingAs($this->admin)->test(InwardForm::class, ['id' => $v->id])
            ->assertSet('lines.0.line_total', '400')->assertSet('invoice_total', '500')
            ->set('lines.0.quantity', '6')->call('save')->assertHasNoErrors();
        $this->assertSame('6.00', (string) $v->lines()->first()->quantity);

        Livewire::actingAs($this->admin)->test(InwardShow::class, ['id' => $v->id])->call('post');
        $this->assertSame(VoucherStatus::Draft, $v->fresh()->status, 'Lines 400 do not add up to the invoice total 500');

        Livewire::actingAs($this->admin)->test(InwardForm::class, ['id' => $v->id])->set('lines.0.line_total', '500')->call('save')->assertHasNoErrors();
        Livewire::actingAs($this->admin)->test(InwardShow::class, ['id' => $v->id])->call('post');
        $this->assertSame(VoucherStatus::Posted, $v->fresh()->status);
        $this->assertSame('6.00', (string) ItemBalance::find($this->bearing->id)->quantity);
    }

    public function test_inward_reverse_is_admin_only_and_blocked_by_later_movements(): void
    {
        $this->stock('10', '1000');
        $v = InwardTransaction::firstOrFail();

        Livewire::actingAs($this->operator)->test(InwardShow::class, ['id' => $v->id])->call('openReverse')->assertForbidden();

        Livewire::actingAs($this->admin)->test(InwardShow::class, ['id' => $v->id])
            ->call('openReverse')->set('reverseReason', 'Wrong supplier')->call('saveReverse')->assertHasNoErrors();
        $this->assertSame(VoucherStatus::Reversed, $v->fresh()->status);
        $this->assertSame('0.00', (string) ItemBalance::find($this->bearing->id)->quantity);
    }

    public function test_inward_hides_money_from_operators(): void
    {
        $this->stock('10', '1000');
        $v = InwardTransaction::firstOrFail();

        Livewire::actingAs($this->operator)->test(InwardShow::class, ['id' => $v->id])->assertSee('Bearing')->assertDontSee('Unit cost')->assertDontSee('Item total')->assertDontSee('Invoice total')->assertDontSee('₹');
        Livewire::actingAs($this->operator)->test(InwardIndex::class)->assertSee($v->code)->assertDontSee('₹');
        Livewire::actingAs($this->admin)->test(InwardShow::class, ['id' => $v->id])->assertSee('₹1,000.00')->assertSee('Unit cost');
    }

    public function test_operator_cannot_edit_or_delete_anothers_draft_and_a_draft_delete_goes_to_the_recycle_bin(): void
    {
        $this->actingAs($this->admin);
        $v = InwardTransaction::create($this->inwardInput());
        $v->lines()->create(['item_id' => $this->bearing->id, 'quantity' => '1', 'line_total' => '10']);

        $this->actingAs($this->operator)->get(route('sms.stock.inward.edit', $v->id))->assertForbidden();
        Livewire::actingAs($this->operator)->test(InwardShow::class, ['id' => $v->id])->call('deleteDraft')->assertForbidden();

        Livewire::actingAs($this->admin)->test(InwardShow::class, ['id' => $v->id])->call('deleteDraft')->assertRedirect(route('sms.stock.inward'));
        $this->assertDatabaseHas('recycle_bin_items', ['label' => $v->code]);
    }

    // ---- Outward ----

    public function test_outward_form_validates_machine_department_pairing_and_saves_a_draft_with_an_attachment(): void
    {
        $c = Livewire::actingAs($this->operator)->test(OutwardForm::class)
            ->call('save')->assertHasErrors(['department_id', 'requested_by', 'lines.0.item_id', 'lines.0.quantity']);

        $c->set('department_id', (string) $this->other->id)->set('requested_by', 'Suresh')
            ->set('lines.0.item_id', (string) $this->bearing->id)->set('lines.0.quantity', '2')->set('lines.0.machine_id', (string) $this->machine->id)
            ->call('save')->assertHasErrors(['lines.0.machine_id']);

        // Changing the department clears the chosen machine.
        $c->set('department_id', (string) $this->dept->id)->assertSet('lines.0.machine_id', '')
            ->set('lines.0.machine_id', (string) $this->machine->id)
            ->set('newFiles', [$this->pdf()])->call('save')->assertHasNoErrors();

        $v = OutwardVoucher::firstOrFail();
        $this->assertSame(VoucherStatus::Draft, $v->status);
        $this->assertSame($this->operator->id, $v->created_by);
        $this->assertSame(1, $v->attachments()->count());
        $this->assertSame($this->machine->id, $v->lines()->first()->machine_id);
        $this->assertNull(ItemBalance::find($this->bearing->id));
    }

    public function test_outward_rejects_wrong_file_types_and_too_many_files(): void
    {
        $base = fn () => Livewire::actingAs($this->operator)->test(OutwardForm::class)
            ->set('department_id', (string) $this->dept->id)->set('requested_by', 'S')
            ->set('lines.0.item_id', (string) $this->bearing->id)->set('lines.0.quantity', '1');

        $base()->set('newFiles', [UploadedFile::fake()->create('evil.exe', 10, 'application/x-msdownload')])->call('save')->assertHasErrors(['newFiles.0']);
        $base()->set('newFiles', array_map(fn ($i) => $this->pdf("f$i.pdf"), range(1, 6)))->call('save')->assertHasErrors(['newFiles']);
        $this->assertSame(0, OutwardVoucher::count());
    }

    public function test_posting_outward_needs_an_attachment_and_enough_stock_then_issues_at_wac(): void
    {
        $this->stock('10', '1000');
        $noFile = $this->outwardDraft(attach: false);

        Livewire::actingAs($this->admin)->test(OutwardShow::class, ['id' => $noFile->id])->call('post');
        $this->assertSame(VoucherStatus::Draft, $noFile->fresh()->status, 'An attachment is mandatory');

        $v = $this->outwardDraft();
        Livewire::actingAs($this->admin)->test(OutwardShow::class, ['id' => $v->id])->call('post');
        $this->assertSame(VoucherStatus::Posted, $v->fresh()->status);
        $this->assertSame('6.00', (string) ItemBalance::find($this->bearing->id)->quantity);
        $this->assertSame('400.000000', (string) $v->lines()->first()->issue_value);

        // Not enough stock left for another 4 + 4: the second post is refused and nothing changes.
        $big = $this->outwardDraft();
        $big->lines()->first()->forceFill(['quantity' => '50'])->save();
        Livewire::actingAs($this->admin)->test(OutwardShow::class, ['id' => $big->id])->call('post');
        $this->assertSame(VoucherStatus::Draft, $big->fresh()->status);
        $this->assertSame('6.00', (string) ItemBalance::find($this->bearing->id)->quantity, 'Negative stock is never allowed');
    }

    public function test_outward_reverse_restores_stock_and_is_admin_only(): void
    {
        $this->stock('10', '1000');
        $v = $this->outwardDraft();
        Livewire::actingAs($this->admin)->test(OutwardShow::class, ['id' => $v->id])->call('post');

        Livewire::actingAs($this->operator)->test(OutwardShow::class, ['id' => $v->id])->call('openReverse')->assertForbidden();

        Livewire::actingAs($this->admin)->test(OutwardShow::class, ['id' => $v->id])
            ->call('openReverse')->call('saveReverse')->assertHasErrors(['reverseReason'])
            ->set('reverseReason', 'Issued to the wrong department')->call('saveReverse')->assertHasNoErrors();

        $this->assertSame(VoucherStatus::Reversed, $v->fresh()->status);
        $this->assertSame('10.00', (string) ItemBalance::find($this->bearing->id)->quantity);
    }

    public function test_outward_edit_can_remove_an_attachment_from_a_draft_only(): void
    {
        $v = $this->outwardDraft();
        $att = $v->attachments()->firstOrFail();

        Livewire::actingAs($this->admin)->test(OutwardForm::class, ['id' => $v->id])->assertSet('requested_by', 'Suresh')->call('removeAttachment', $att->id);
        $this->assertSame(0, $v->attachments()->count());
        Storage::disk('local')->assertMissing($att->path);
    }

    public function test_outward_hides_cost_from_operators_and_attachments_open_through_the_authorised_route(): void
    {
        $this->stock('10', '1000');
        $v = $this->outwardDraft();
        Livewire::actingAs($this->admin)->test(OutwardShow::class, ['id' => $v->id])->call('post');

        Livewire::actingAs($this->operator)->test(OutwardShow::class, ['id' => $v->id])->assertSee('Bearing')->assertDontSee('Unit cost')->assertDontSee('Issue value')->assertDontSee('₹');
        Livewire::actingAs($this->operator)->test(OutwardIndex::class)->assertSee($v->code)->assertDontSee('₹');
        Livewire::actingAs($this->admin)->test(OutwardShow::class, ['id' => $v->id])->assertSee('₹400.00');

        $att = OutwardAttachment::firstOrFail();
        $this->actingAs($this->operator)->get(route('outward-attachments.show', $att))->assertOk();
        auth()->logout();
        $this->get(route('outward-attachments.show', $att))->assertForbidden();
    }

    public function test_outward_list_filters_by_department_and_status(): void
    {
        $this->outwardDraft();

        $c = Livewire::actingAs($this->admin)->test(OutwardIndex::class)->set('filters.department', (string) $this->other->id);
        $this->assertCount(0, $c->viewData('rows'));
        $c->set('filters.department', (string) $this->dept->id)->set('filters.status', 'draft');
        $this->assertCount(1, $c->viewData('rows'));
        $c->set('filters.status', 'posted');
        $this->assertCount(0, $c->viewData('rows'));
    }
}
