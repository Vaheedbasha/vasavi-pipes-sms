<?php

namespace Tests\Feature;

use App\Enums\MovementType;
use App\Enums\SupplierReturnStatus;
use App\Exceptions\StockException;
use App\Filament\Resources\SupplierReturns\Pages\CreateSupplierReturn;
use App\Filament\Resources\SupplierReturns\Pages\ViewSupplierReturn;
use App\Models\Category;
use App\Models\Department;
use App\Models\InwardTransaction;
use App\Models\Item;
use App\Models\ItemBalance;
use App\Models\OutwardVoucher;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SupplierReturn;
use App\Models\Uom;
use App\Models\User;
use App\Services\InwardService;
use App\Services\OutwardService;
use App\Services\ReturnAttachmentService;
use App\Services\SupplierReturnService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use LogicException;
use Tests\TestCase;

class SupplierReturnTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $operator;

    private Item $item;

    private InwardTransaction $inward;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->admin = User::factory()->admin()->create();
        $this->operator = User::factory()->create();
        $this->actingAs($this->admin);

        $category = Category::create(['name' => 'Mech']);
        $uom = Uom::create(['name' => 'Nos']);
        $this->item = Item::create(['name' => 'Bearing', 'category_id' => $category->id, 'uom_id' => $uom->id, 'min_stock' => 0]);

        // 10 received for 1000 (unit cost 100).
        $supplier = Supplier::create(['name' => 'Sri Hydraulics', 'contact_person' => 'R', 'phone' => '9876543210', 'address' => 'Hyd']);
        $this->inward = InwardTransaction::create(['supplier_id' => $supplier->id, 'invoice_number' => 'I1', 'invoice_date' => now()->toDateString(), 'transaction_date' => now()->toDateString()]);
        $this->inward->lines()->create(['item_id' => $this->item->id, 'quantity' => 10, 'line_total' => 1000]);
        InwardService::post($this->inward, $this->admin);
    }

    private function balance(): ItemBalance
    {
        return ItemBalance::findOrFail($this->item->id);
    }

    private function draft(string $qty, ?User $as = null): SupplierReturn
    {
        $this->actingAs($as ?? $this->admin);
        $return = SupplierReturn::create(['inward_transaction_id' => $this->inward->id, 'reason' => 'Damaged on arrival']);
        $return->lines()->create(['inward_line_id' => $this->inward->lines()->first()->id, 'quantity' => $qty]);

        return $return;
    }

    private function approved(string $qty): SupplierReturn
    {
        $return = $this->draft($qty, $this->operator);
        SupplierReturnService::submit($return, $this->operator);
        SupplierReturnService::approve($return->fresh(), $this->admin);

        return $return->fresh();
    }

    public function test_submit_and_approval_never_change_stock(): void
    {
        $return = $this->draft('4', $this->operator);
        $this->assertMatchesRegularExpression('/^SRT-\d{4}$/', $return->code);
        $this->assertSame($this->inward->supplier_id, $return->supplier_id);

        SupplierReturnService::submit($return, $this->operator);
        $this->assertSame(SupplierReturnStatus::PendingApproval, $return->fresh()->status);
        $this->assertSame('10.00', $this->balance()->quantity);

        SupplierReturnService::approve($return->fresh(), $this->admin);
        $this->assertSame(SupplierReturnStatus::Approved, $return->fresh()->status);
        $this->assertSame($this->admin->id, $return->fresh()->decided_by);
        $this->assertSame('10.00', $this->balance()->quantity);
        $this->assertSame(0, StockMovement::where('movement_type', MovementType::SupplierReturn->value)->count());
    }

    public function test_posting_after_dispatch_issues_at_original_inward_cost(): void
    {
        $return = $this->approved('4');

        SupplierReturnService::post($return, $this->operator, now()->toDateString());

        $return->refresh();
        $this->assertSame(SupplierReturnStatus::Posted, $return->status);
        $this->assertSame($this->operator->id, $return->posted_by);
        $this->assertSame('6.00', $this->balance()->quantity);
        $this->assertSame('600.000000', $this->balance()->stock_value);

        $line = $return->lines()->first();
        $this->assertSame('100.000000', $line->unit_cost);
        $this->assertSame('400.000000', $line->return_value);
        $m = StockMovement::find($line->stock_movement_id);
        $this->assertSame(MovementType::SupplierReturn, $m->movement_type);
        $this->assertSame('4.00', $m->quantity_out);
    }

    public function test_return_uses_original_cost_even_after_wac_moves(): void
    {
        $second = InwardTransaction::create(['supplier_id' => $this->inward->supplier_id, 'invoice_number' => 'I2', 'invoice_date' => now()->toDateString(), 'transaction_date' => now()->toDateString()]);
        $second->lines()->create(['item_id' => $this->item->id, 'quantity' => 10, 'line_total' => 3000]); // WAC now 200
        InwardService::post($second, $this->admin);

        $return = $this->approved('2');
        SupplierReturnService::post($return, $this->admin);

        $this->assertSame('200.000000', $return->lines()->first()->return_value); // 2 x original 100, not WAC 200
    }

    public function test_only_admin_approves_and_rejection_needs_reason(): void
    {
        $return = $this->draft('2', $this->operator);
        SupplierReturnService::submit($return, $this->operator);

        foreach ([fn () => SupplierReturnService::approve($return->fresh(), $this->operator), fn () => SupplierReturnService::reject($return->fresh(), $this->operator, 'no')] as $attempt) {
            try {
                $attempt();
                $this->fail('operator decided');
            } catch (AuthorizationException) {
            }
        }

        try {
            SupplierReturnService::reject($return->fresh(), $this->admin, '  ');
            $this->fail('rejected without reason');
        } catch (StockException) {
        }

        SupplierReturnService::reject($return->fresh(), $this->admin, 'Supplier will replace on site');
        $this->assertSame(SupplierReturnStatus::Rejected, $return->fresh()->status);
        $this->assertSame('10.00', $this->balance()->quantity);

        $this->expectException(AuthorizationException::class); // final
        SupplierReturnService::post($return->fresh(), $this->admin);
    }

    public function test_cannot_post_unapproved_or_twice(): void
    {
        $return = $this->draft('2');
        try {
            SupplierReturnService::post($return, $this->admin);
            $this->fail('posted a draft');
        } catch (AuthorizationException) {
        }

        $approved = $this->approved('2');
        SupplierReturnService::post($approved, $this->admin);

        $this->expectException(AuthorizationException::class);
        SupplierReturnService::post($approved->fresh(), $this->admin);
    }

    public function test_quantity_held_by_other_returns_limits_what_can_be_returned(): void
    {
        $this->approved('7');

        $second = $this->draft('4'); // only 3 left
        try {
            SupplierReturnService::submit($second, $this->admin);
            $this->fail('over-returned');
        } catch (StockException $e) {
            $this->assertStringContainsString('still returnable', $e->getMessage());
        }

        $third = $this->draft('3');
        SupplierReturnService::submit($third, $this->admin); // exactly what is left is fine
        $this->assertSame(SupplierReturnStatus::PendingApproval, $third->fresh()->status);
    }

    public function test_rejected_return_releases_its_quantity(): void
    {
        $first = $this->draft('9');
        SupplierReturnService::submit($first, $this->admin);
        SupplierReturnService::reject($first->fresh(), $this->admin, 'Not needed');

        $second = $this->draft('9');
        SupplierReturnService::submit($second, $this->admin);
        $this->assertSame(SupplierReturnStatus::PendingApproval, $second->fresh()->status);
    }

    public function test_posting_is_refused_when_stock_has_been_used_since(): void
    {
        $return = $this->approved('8');

        $dept = Department::create(['name' => 'D']);
        $outward = OutwardVoucher::create(['department_id' => $dept->id, 'transaction_date' => now()->toDateString(), 'requested_by' => 'X']);
        $outward->lines()->create(['item_id' => $this->item->id, 'quantity' => 5]);
        Storage::disk('local')->put('outward-attachments/a.pdf', "%PDF-1.4\n%%EOF");
        OutwardService::attachStored($outward, 'outward-attachments/a.pdf', 'a.pdf', $this->admin);
        OutwardService::post($outward, $this->admin);

        try {
            SupplierReturnService::post($return, $this->admin);
            $this->fail('negative stock allowed');
        } catch (StockException $e) {
            $this->assertStringContainsString('Insufficient stock', $e->getMessage());
        }

        $this->assertSame(SupplierReturnStatus::Approved, $return->fresh()->status);
        $this->assertSame('5.00', $this->balance()->quantity);
    }

    public function test_dispatch_date_cannot_be_future_or_before_the_inward(): void
    {
        $return = $this->approved('1');

        try {
            SupplierReturnService::post($return, $this->admin, now()->addDay()->toDateString());
            $this->fail('future date accepted');
        } catch (StockException) {
        }

        $this->expectException(StockException::class);
        SupplierReturnService::post($return, $this->admin, now()->subDay()->toDateString());
    }

    public function test_no_legacy_exception_opening_stock_only_items_cannot_be_returned(): void
    {
        // The return must reference an Inward line: a line from another voucher is rejected by the database,
        // and there is no way to reference Opening Stock at all.
        $other = InwardTransaction::create(['supplier_id' => $this->inward->supplier_id, 'invoice_number' => 'I9', 'invoice_date' => now()->toDateString(), 'transaction_date' => now()->toDateString()]);
        $otherLine = $other->lines()->create(['item_id' => $this->item->id, 'quantity' => 1, 'line_total' => 10]);
        $return = SupplierReturn::create(['inward_transaction_id' => $this->inward->id, 'reason' => 'x']);

        $this->expectException(QueryException::class); // composite FK
        $return->lines()->create(['inward_line_id' => $otherLine->id, 'quantity' => 1]);
    }

    public function test_return_against_a_draft_inward_cannot_be_submitted(): void
    {
        $draftInward = InwardTransaction::create(['supplier_id' => $this->inward->supplier_id, 'invoice_number' => 'I10', 'invoice_date' => now()->toDateString(), 'transaction_date' => now()->toDateString()]);
        $line = $draftInward->lines()->create(['item_id' => $this->item->id, 'quantity' => 1, 'line_total' => 10]);
        $return = SupplierReturn::create(['inward_transaction_id' => $draftInward->id, 'reason' => 'x']);
        $return->lines()->create(['inward_line_id' => $line->id, 'quantity' => 1]);

        $this->expectException(StockException::class);
        SupplierReturnService::submit($return, $this->admin);
    }

    public function test_inward_with_live_return_cannot_be_reversed(): void
    {
        $return = $this->approved('2');

        try {
            InwardService::reverse($this->inward->fresh(), $this->admin, 'wrong');
            $this->fail('inward reversed under a live return');
        } catch (StockException $e) {
            $this->assertStringContainsString('Supplier Returns', $e->getMessage());
        }

    }

    public function test_reverse_is_admin_only_exact_and_releases_quantity(): void
    {
        $return = $this->approved('3');
        SupplierReturnService::post($return, $this->operator);

        try {
            SupplierReturnService::reverse($return->fresh(), $this->operator, 'x');
            $this->fail('operator reversed');
        } catch (AuthorizationException) {
        }

        SupplierReturnService::reverse($return->fresh(), $this->admin, 'Supplier cancelled the return');

        $this->assertSame(SupplierReturnStatus::Reversed, $return->fresh()->status);
        $this->assertSame('10.00', $this->balance()->quantity);
        $this->assertSame('1000.000000', $this->balance()->stock_value);
        $this->assertSame('10.00', $this->inward->lines()->first()->returnableQuantity());
    }

    public function test_last_returned_unit_takes_remaining_value(): void
    {
        $first = $this->approved('4');
        SupplierReturnService::post($first, $this->admin);
        $second = $this->approved('6');
        SupplierReturnService::post($second, $this->admin);

        $this->assertSame('600.000000', $second->lines()->first()->return_value); // 1000 - 400
        $this->assertSame('0.00', $this->balance()->quantity);
        $this->assertSame('0.000000', $this->balance()->stock_value);
    }

    public function test_submitted_return_is_frozen(): void
    {
        $return = $this->draft('2');
        SupplierReturnService::submit($return, $this->admin);

        try {
            $return->fresh()->update(['reason' => 'changed']);
            $this->fail('edit allowed');
        } catch (LogicException) {
        }

        $this->expectException(LogicException::class);
        $return->lines()->first()->update(['quantity' => 5]);
    }

    public function test_attachments_are_optional_and_validated_on_content(): void
    {
        $return = $this->draft('2', $this->operator);
        SupplierReturnService::submit($return, $this->operator); // no attachment needed

        $draft = $this->draft('1', $this->operator);
        Storage::disk('local')->put('return-attachments/ok.pdf', "%PDF-1.4\n%%EOF");
        $attachment = ReturnAttachmentService::attachStored($draft, 'return-attachments/ok.pdf', 'dn.pdf', $this->operator);
        $this->assertSame('application/pdf', $attachment->mime_type);

        Storage::disk('local')->put('return-attachments/bad.pdf', '<?php echo 1;');
        try {
            ReturnAttachmentService::attachStored($draft, 'return-attachments/bad.pdf', 'bad.pdf', $this->operator);
            $this->fail('bad file accepted');
        } catch (StockException) {
        }
        Storage::disk('local')->assertMissing('return-attachments/bad.pdf');

        $this->actingAs($this->operator)->get(route('return-attachments.show', $attachment))->assertOk();
        auth()->logout();
        $this->get(route('return-attachments.show', $attachment))->assertForbidden();
    }

    public function test_operator_cannot_see_cost_on_the_view_page(): void
    {
        $return = $this->approved('4');
        SupplierReturnService::post($return, $this->admin);

        $this->actingAs($this->operator);
        Livewire::test(ViewSupplierReturn::class, ['record' => $return->getKey()])
            ->assertSuccessful()
            ->assertDontSee('400.00')
            ->assertDontSee('100.00');
    }

    public function test_create_form_saves_a_draft(): void
    {
        $this->actingAs($this->operator);

        Livewire::test(CreateSupplierReturn::class)
            ->fillForm([
                'inward_transaction_id' => $this->inward->id,
                'reason' => 'Wrong grade supplied',
                'credit_note_reference' => 'CN-77',
                'lines' => [['inward_line_id' => $this->inward->lines()->first()->id, 'quantity' => 3]],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(1, SupplierReturn::count());
        $this->assertSame('CN-77', SupplierReturn::first()->credit_note_reference);
        $this->assertSame('10.00', $this->balance()->quantity);
    }

    public function test_create_form_rejects_more_than_returnable(): void
    {
        $this->actingAs($this->operator);

        Livewire::test(CreateSupplierReturn::class)
            ->fillForm([
                'inward_transaction_id' => $this->inward->id,
                'reason' => 'x',
                'lines' => [['inward_line_id' => $this->inward->lines()->first()->id, 'quantity' => 11]],
            ])
            ->call('create')
            ->assertHasFormErrors();

        $this->assertSame(0, SupplierReturn::count());
    }
}
