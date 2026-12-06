<?php

namespace Tests\Feature;

use App\Enums\MovementType;
use App\Enums\VoucherStatus;
use App\Exceptions\StockException;
use App\Filament\Resources\DepartmentReturns\Pages\CreateDepartmentReturn;
use App\Filament\Resources\DepartmentReturns\Pages\ViewDepartmentReturn;
use App\Models\Category;
use App\Models\Department;
use App\Models\DepartmentReturn;
use App\Models\InwardTransaction;
use App\Models\Item;
use App\Models\ItemBalance;
use App\Models\OutwardVoucher;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\Uom;
use App\Models\User;
use App\Services\DepartmentReturnService;
use App\Services\InwardService;
use App\Services\OutwardService;
use App\Services\ReturnAttachmentService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use LogicException;
use Tests\TestCase;

class DepartmentReturnTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $operator;

    private Department $dept;

    private Item $item;

    private OutwardVoucher $outward;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->admin = User::factory()->admin()->create();
        $this->operator = User::factory()->create();
        $this->actingAs($this->admin);

        $category = Category::create(['name' => 'Mech']);
        $uom = Uom::create(['name' => 'Nos']);
        $this->dept = Department::create(['name' => 'Extrusion']);
        $this->item = Item::create(['name' => 'Bearing', 'category_id' => $category->id, 'uom_id' => $uom->id, 'min_stock' => 0]);

        // 10 in at 1000 (WAC 100); issue 6 -> value 600, stock 4.
        $supplier = Supplier::create(['name' => 'S', 'contact_person' => 'R', 'phone' => '9876543210', 'address' => 'Hyd']);
        $inward = InwardTransaction::create(['supplier_id' => $supplier->id, 'invoice_number' => 'I1', 'invoice_date' => now()->toDateString(), 'transaction_date' => now()->toDateString()]);
        $inward->lines()->create(['item_id' => $this->item->id, 'quantity' => 10, 'line_total' => 1000]);
        InwardService::post($inward, $this->admin);

        $this->outward = OutwardVoucher::create(['department_id' => $this->dept->id, 'transaction_date' => now()->toDateString(), 'requested_by' => 'Ramesh']);
        $this->outward->lines()->create(['item_id' => $this->item->id, 'quantity' => 6]);
        $path = 'outward-attachments/x.pdf';
        Storage::disk('local')->put($path, "%PDF-1.4\n%%EOF");
        OutwardService::attachStored($this->outward, $path, 'slip.pdf', $this->admin);
        OutwardService::post($this->outward, $this->admin);
    }

    private function balance(): ItemBalance
    {
        return ItemBalance::findOrFail($this->item->id);
    }

    /** @return DepartmentReturn */
    private function draft(string $received, string $accepted, string $rejected, ?User $as = null)
    {
        $this->actingAs($as ?? $this->admin);
        $return = DepartmentReturn::create([
            'outward_voucher_id' => $this->outward->id,
            'transaction_date' => now()->toDateString(),
            'reason' => 'Not needed',
            'inspection_remarks' => 'Checked on receipt',
        ]);
        $return->lines()->create([
            'outward_line_id' => $this->outward->lines()->first()->id,
            'received_quantity' => $received, 'accepted_quantity' => $accepted, 'rejected_quantity' => $rejected,
        ]);

        return $return;
    }

    public function test_draft_does_not_change_stock_and_copies_department(): void
    {
        $return = $this->draft('2', '2', '0');

        $this->assertMatchesRegularExpression('/^DRT-\d{4}$/', $return->code);
        $this->assertSame($this->dept->id, $return->department_id);
        $this->assertSame('4.00', $this->balance()->quantity);
    }

    public function test_only_accepted_quantity_returns_to_stock_at_original_outward_value(): void
    {
        $return = $this->draft('3', '2', '1', $this->operator);
        DepartmentReturnService::post($return, $this->operator);

        $this->assertSame(VoucherStatus::Posted, $return->fresh()->status);
        $this->assertSame('6.00', $this->balance()->quantity); // 4 + 2 accepted, 1 rejected ignored
        $line = $return->lines()->first();
        $this->assertSame('100.000000', $line->unit_cost);
        $this->assertSame('200.000000', $line->return_value);

        $m = StockMovement::find($line->stock_movement_id);
        $this->assertSame(MovementType::DepartmentReturn, $m->movement_type);
        $this->assertSame('2.00', $m->quantity_in);
        $this->assertSame($this->operator->id, $m->created_by);
        $this->assertSame(1, StockMovement::where('movement_type', MovementType::DepartmentReturn->value)->count());
    }

    public function test_fully_rejected_return_posts_without_touching_stock(): void
    {
        $return = $this->draft('2', '0', '2');
        DepartmentReturnService::post($return, $this->admin);

        $this->assertSame('4.00', $this->balance()->quantity);
        $this->assertSame(0, StockMovement::where('movement_type', MovementType::DepartmentReturn->value)->count());
        $this->assertNull($return->lines()->first()->stock_movement_id);
    }

    public function test_accepted_plus_rejected_must_equal_received(): void
    {
        $this->expectException(QueryException::class);
        $this->draft('3', '1', '1');
    }

    public function test_cannot_return_more_than_remaining_returnable(): void
    {
        DepartmentReturnService::post($this->draft('4', '4', '0'), $this->admin);

        $second = $this->draft('3', '3', '0'); // only 2 still returnable
        try {
            DepartmentReturnService::post($second, $this->admin);
            $this->fail('Expected StockException');
        } catch (StockException $e) {
            $this->assertStringContainsString('still returnable', $e->getMessage());
        }

        $this->assertSame('8.00', $this->balance()->quantity);
        $this->assertSame(VoucherStatus::Draft, $second->fresh()->status);
    }

    public function test_rejected_quantity_counts_against_the_returnable_limit(): void
    {
        DepartmentReturnService::post($this->draft('5', '1', '4'), $this->admin);

        $this->expectException(StockException::class);
        DepartmentReturnService::post($this->draft('2', '2', '0'), $this->admin); // only 1 left
    }

    public function test_last_accepted_unit_takes_remaining_value_so_totals_do_not_drift(): void
    {
        DepartmentReturnService::post($this->draft('4', '4', '0'), $this->admin);
        $second = $this->draft('2', '2', '0');
        DepartmentReturnService::post($second, $this->admin);

        $this->assertSame('200.000000', $second->lines()->first()->return_value); // 600 - 400
    }

    public function test_return_must_reference_a_posted_outward_and_not_predate_it(): void
    {
        $draftOutward = OutwardVoucher::create(['department_id' => $this->dept->id, 'transaction_date' => now()->toDateString(), 'requested_by' => 'X']);
        $draftOutward->lines()->create(['item_id' => $this->item->id, 'quantity' => 1]);
        $return = DepartmentReturn::create(['outward_voucher_id' => $draftOutward->id, 'transaction_date' => now()->toDateString(), 'reason' => 'r', 'inspection_remarks' => 'i']);
        $return->lines()->create(['outward_line_id' => $draftOutward->lines()->first()->id, 'received_quantity' => 1, 'accepted_quantity' => 1, 'rejected_quantity' => 0]);

        try {
            DepartmentReturnService::post($return, $this->admin);
            $this->fail('posted against a draft outward');
        } catch (StockException $e) {
            $this->assertStringContainsString('posted Outward', $e->getMessage());
        }

        $early = $this->draft('1', '1', '0');
        $early->forceFill(['transaction_date' => now()->subDay()->toDateString()])->save();
        $this->expectException(StockException::class);
        DepartmentReturnService::post($early, $this->admin);
    }

    public function test_line_must_belong_to_the_chosen_outward_voucher(): void
    {
        $other = OutwardVoucher::create(['department_id' => $this->dept->id, 'transaction_date' => now()->toDateString(), 'requested_by' => 'Y']);
        $otherLine = $other->lines()->create(['item_id' => $this->item->id, 'quantity' => 1]);
        $return = DepartmentReturn::create(['outward_voucher_id' => $this->outward->id, 'transaction_date' => now()->toDateString(), 'reason' => 'r', 'inspection_remarks' => 'i']);

        $this->expectException(QueryException::class); // composite FK
        $return->lines()->create(['outward_line_id' => $otherLine->id, 'received_quantity' => 1, 'accepted_quantity' => 1, 'rejected_quantity' => 0]);
    }

    public function test_posted_return_is_immutable_and_original_outward_cannot_change(): void
    {
        $return = $this->draft('1', '1', '0');
        DepartmentReturnService::post($return, $this->admin);

        try {
            $return->fresh()->update(['reason' => 'changed']);
            $this->fail('edit allowed');
        } catch (LogicException) {
        }

        $this->expectException(LogicException::class);
        $return->lines()->first()->update(['accepted_quantity' => 0, 'rejected_quantity' => 1]);
    }

    public function test_outward_with_posted_return_cannot_be_reversed_until_return_is_reversed(): void
    {
        $return = $this->draft('2', '2', '0');
        DepartmentReturnService::post($return, $this->admin);

        try {
            OutwardService::reverse($this->outward->fresh(), $this->admin, 'wrong');
            $this->fail('outward reversed with live return');
        } catch (StockException $e) {
            $this->assertStringContainsString('Department Returns', $e->getMessage());
        }

        DepartmentReturnService::reverse($return->fresh(), $this->admin, 'Entered in error');
        OutwardService::reverse($this->outward->fresh(), $this->admin, 'wrong');
        $this->assertSame('10.00', $this->balance()->quantity);
    }

    public function test_reverse_is_admin_only_exact_and_frees_returnable_quantity(): void
    {
        $return = $this->draft('2', '2', '0');
        DepartmentReturnService::post($return, $this->admin);

        try {
            DepartmentReturnService::reverse($return->fresh(), $this->operator, 'x');
            $this->fail('operator reversed');
        } catch (AuthorizationException) {
        }

        DepartmentReturnService::reverse($return->fresh(), $this->admin, 'Entered in error');

        $this->assertSame(VoucherStatus::Reversed, $return->fresh()->status);
        $this->assertSame('4.00', $this->balance()->quantity);
        $this->assertSame('400.000000', $this->balance()->stock_value);
        $this->assertSame('6.00', $this->outward->lines()->first()->returnableQuantity());
    }

    public function test_reverse_blocked_when_returned_stock_already_used(): void
    {
        $return = $this->draft('2', '2', '0');
        DepartmentReturnService::post($return, $this->admin);

        $next = OutwardVoucher::create(['department_id' => $this->dept->id, 'transaction_date' => now()->toDateString(), 'requested_by' => 'Z']);
        $next->lines()->create(['item_id' => $this->item->id, 'quantity' => 1]);
        Storage::disk('local')->put('outward-attachments/y.pdf', "%PDF-1.4\n%%EOF");
        OutwardService::attachStored($next, 'outward-attachments/y.pdf', 'y.pdf', $this->admin);
        OutwardService::post($next, $this->admin);

        $this->expectException(StockException::class);
        DepartmentReturnService::reverse($return->fresh(), $this->admin, 'late');
    }

    public function test_operator_cannot_post_anothers_draft_or_see_cost(): void
    {
        $return = $this->draft('2', '2', '0', $this->admin);

        try {
            DepartmentReturnService::post($return, $this->operator);
            $this->fail('posted by non-owner');
        } catch (AuthorizationException) {
        }

        DepartmentReturnService::post($return, $this->admin);

        $this->actingAs($this->operator);
        Livewire::test(ViewDepartmentReturn::class, ['record' => $return->getKey()])
            ->assertSuccessful()
            ->assertDontSee('200.00')
            ->assertDontSee('100.00');
    }

    public function test_create_form_saves_a_draft(): void
    {
        $this->actingAs($this->operator);

        Livewire::test(CreateDepartmentReturn::class)
            ->fillForm([
                'outward_voucher_id' => $this->outward->id,
                'reason' => 'Job cancelled',
                'inspection_remarks' => 'Unused, sealed',
                'lines' => [['outward_line_id' => $this->outward->lines()->first()->id, 'received_quantity' => 2, 'accepted_quantity' => 1, 'rejected_quantity' => 1]],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(1, DepartmentReturn::count());
        $this->assertSame($this->operator->id, DepartmentReturn::first()->created_by);
    }

    public function test_create_form_rejects_unbalanced_quantities(): void
    {
        $this->actingAs($this->operator);

        Livewire::test(CreateDepartmentReturn::class)
            ->fillForm([
                'outward_voucher_id' => $this->outward->id,
                'reason' => 'x',
                'inspection_remarks' => 'y',
                'lines' => [['outward_line_id' => $this->outward->lines()->first()->id, 'received_quantity' => 2, 'accepted_quantity' => 1, 'rejected_quantity' => 0]],
            ])
            ->call('create')
            ->assertHasFormErrors();

        $this->assertSame(0, DepartmentReturn::count());
    }

    public function test_attachments_are_optional_for_department_returns(): void
    {
        $return = $this->draft('1', '1', '0', $this->operator);
        DepartmentReturnService::post($return, $this->operator); // posts without any attachment
        $this->assertSame(VoucherStatus::Posted, $return->fresh()->status);

        $second = $this->draft('1', '1', '0', $this->operator);
        Storage::disk('local')->put('return-attachments/note.pdf', "%PDF-1.4\n%%EOF");
        $attachment = ReturnAttachmentService::attachStored($second, 'return-attachments/note.pdf', 'note.pdf', $this->operator);

        $this->actingAs($this->operator)->get(route('return-attachments.show', $attachment))->assertOk();
        $second->delete();
        Storage::disk('local')->assertMissing('return-attachments/note.pdf');
    }
}
