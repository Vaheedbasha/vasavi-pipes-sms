<?php

namespace Tests\Feature;

use App\Enums\MovementType;
use App\Enums\VerificationStatus;
use App\Exceptions\StockException;
use App\Filament\Resources\StockVerifications\Pages\CreateStockVerification;
use App\Filament\Resources\StockVerifications\Pages\ViewStockVerification;
use App\Models\Category;
use App\Models\Department;
use App\Models\InwardTransaction;
use App\Models\Item;
use App\Models\ItemBalance;
use App\Models\OutwardVoucher;
use App\Models\StockMovement;
use App\Models\StockVerification;
use App\Models\Supplier;
use App\Models\Uom;
use App\Models\User;
use App\Services\InwardService;
use App\Services\OutwardService;
use App\Services\StockVerificationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use LogicException;
use Tests\TestCase;

class StockVerificationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $operator;

    private Item $item;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->operator = User::factory()->create();
        $this->actingAs($this->admin);

        $category = Category::create(['name' => 'Mech']);
        $uom = Uom::create(['name' => 'Nos']);
        $this->item = Item::create(['name' => 'Bearing', 'category_id' => $category->id, 'uom_id' => $uom->id, 'min_stock' => 0]);

        // 10 on hand at 1000 -> WAC 100
        $supplier = Supplier::create(['name' => 'S', 'contact_person' => 'R', 'phone' => '9876543210', 'address' => 'Hyd']);
        $inward = InwardTransaction::create(['supplier_id' => $supplier->id, 'invoice_number' => 'I1', 'invoice_date' => now()->toDateString(), 'transaction_date' => now()->toDateString()]);
        $inward->lines()->create(['item_id' => $this->item->id, 'quantity' => 10, 'line_total' => 1000]);
        InwardService::post($inward, $this->admin);
    }

    private function balance(): ItemBalance
    {
        return ItemBalance::findOrFail($this->item->id);
    }

    private function draft(string $counted, ?string $reason = 'Recount', ?User $as = null): StockVerification
    {
        $this->actingAs($as ?? $this->admin);
        $verification = StockVerification::create(['count_date' => now()->toDateString()]);
        $verification->lines()->create(['item_id' => $this->item->id, 'counted_quantity' => $counted, 'reason' => $reason]);

        return $verification;
    }

    public function test_draft_and_submission_do_not_change_stock_and_snapshot_the_variance(): void
    {
        $verification = $this->draft('8', 'Damaged', $this->operator);
        $this->assertMatchesRegularExpression('/^SVF-\d{4}$/', $verification->code);

        StockVerificationService::submit($verification, $this->operator);

        $verification->refresh();
        $this->assertSame(VerificationStatus::PendingApproval, $verification->status);
        $line = $verification->lines()->first();
        $this->assertSame('10.00', $line->system_quantity);
        $this->assertSame('-2.00', $line->variance);
        $this->assertSame('10.00', $this->balance()->quantity);
        $this->assertSame(0, StockMovement::where('movement_type', MovementType::Adjustment->value)->count());
    }

    public function test_reason_is_required_when_count_differs(): void
    {
        $verification = $this->draft('8', null);

        $this->expectException(StockException::class);
        $this->expectExceptionMessage('reason is required');
        StockVerificationService::submit($verification, $this->admin);
    }

    public function test_matching_count_needs_no_reason_and_creates_no_movement(): void
    {
        $verification = $this->draft('10', null);
        StockVerificationService::submit($verification, $this->admin);
        StockVerificationService::approve($verification->fresh(), $this->admin);

        $this->assertSame(VerificationStatus::Posted, $verification->fresh()->status);
        $this->assertSame(0, StockMovement::where('movement_type', MovementType::Adjustment->value)->count());
    }

    public function test_approving_a_shortage_issues_at_wac(): void
    {
        $verification = $this->draft('7', 'Missing');
        StockVerificationService::submit($verification, $this->operator->isAdmin() ? $this->operator : $this->admin);
        StockVerificationService::approve($verification->fresh(), $this->admin);

        $this->assertSame('7.00', $this->balance()->quantity);
        $this->assertSame('700.000000', $this->balance()->stock_value);
        $line = $verification->lines()->first();
        $m = StockMovement::find($line->stock_movement_id);
        $this->assertSame(MovementType::Adjustment, $m->movement_type);
        $this->assertSame('3.00', $m->quantity_out);
        $this->assertSame('-300.000000', $line->adjustment_value);
        $this->assertSame($this->admin->id, $verification->fresh()->decided_by);
        $this->assertDatabaseHas('audit_logs', ['action' => 'stockverification.approved', 'subject_id' => $verification->id]);
    }

    public function test_approving_a_surplus_receives_at_wac_without_changing_it(): void
    {
        $verification = $this->draft('12', 'Found in rack');
        StockVerificationService::submit($verification, $this->admin);
        StockVerificationService::approve($verification->fresh(), $this->admin);

        $this->assertSame('12.00', $this->balance()->quantity);
        $this->assertSame('100.000000', $this->balance()->wac);
        $this->assertSame('1200.000000', $this->balance()->stock_value);
        $this->assertSame('200.000000', $verification->lines()->first()->adjustment_value);
    }

    public function test_only_admin_can_approve_or_reject(): void
    {
        $verification = $this->draft('7', 'x', $this->operator);
        StockVerificationService::submit($verification, $this->operator);

        foreach ([fn () => StockVerificationService::approve($verification->fresh(), $this->operator), fn () => StockVerificationService::reject($verification->fresh(), $this->operator, 'no')] as $attempt) {
            try {
                $attempt();
                $this->fail('operator decided');
            } catch (AuthorizationException) {
            }
        }

        $this->assertSame('10.00', $this->balance()->quantity);
    }

    public function test_rejection_needs_a_reason_and_leaves_stock_unchanged(): void
    {
        $verification = $this->draft('7', 'x');
        StockVerificationService::submit($verification, $this->admin);

        try {
            StockVerificationService::reject($verification->fresh(), $this->admin, ' ');
            $this->fail('rejected without reason');
        } catch (StockException) {
        }

        StockVerificationService::reject($verification->fresh(), $this->admin, 'Recount required');
        $this->assertSame(VerificationStatus::Rejected, $verification->fresh()->status);
        $this->assertSame('Recount required', $verification->fresh()->rejection_reason);
        $this->assertSame('10.00', $this->balance()->quantity);

        $this->expectException(AuthorizationException::class); // final: cannot be approved afterwards
        StockVerificationService::approve($verification->fresh(), $this->admin);
    }

    public function test_cannot_approve_twice(): void
    {
        $verification = $this->draft('9', 'x');
        StockVerificationService::submit($verification, $this->admin);
        StockVerificationService::approve($verification->fresh(), $this->admin);

        $this->expectException(AuthorizationException::class);
        StockVerificationService::approve($verification->fresh(), $this->admin);
    }

    public function test_shortage_larger_than_current_stock_is_refused_atomically(): void
    {
        // Count says 2 less... then stock drops below that before approval.
        $verification = $this->draft('2', 'Counted low'); // variance -8 against 10
        StockVerificationService::submit($verification, $this->admin);

        $this->issueFromStock('5'); // now only 5 on hand; -8 would go negative

        try {
            StockVerificationService::approve($verification->fresh(), $this->admin);
            $this->fail('negative stock allowed');
        } catch (StockException $e) {
            $this->assertStringContainsString('Insufficient stock', $e->getMessage());
        }

        $this->assertSame(VerificationStatus::PendingApproval, $verification->fresh()->status);
        $this->assertSame('5.00', $this->balance()->quantity);
    }

    private function issueFromStock(string $qty): void
    {
        $dept = Department::create(['name' => 'D']);
        $outward = OutwardVoucher::create(['department_id' => $dept->id, 'transaction_date' => now()->toDateString(), 'requested_by' => 'X']);
        $outward->lines()->create(['item_id' => $this->item->id, 'quantity' => $qty]);
        Storage::fake('local');
        Storage::disk('local')->put('outward-attachments/a.pdf', "%PDF-1.4\n%%EOF");
        OutwardService::attachStored($outward, 'outward-attachments/a.pdf', 'a.pdf', $this->admin);
        OutwardService::post($outward, $this->admin);
    }

    public function test_counted_figures_are_frozen_after_submission(): void
    {
        $verification = $this->draft('9', 'x');
        StockVerificationService::submit($verification, $this->admin);

        try {
            $verification->fresh()->lines()->first()->update(['counted_quantity' => 10]);
            $this->fail('line edited');
        } catch (LogicException) {
        }

        $this->expectException(LogicException::class);
        $verification->fresh()->update(['notes' => 'tweak']);
    }

    public function test_operator_cannot_submit_another_users_draft_or_see_value(): void
    {
        $verification = $this->draft('7', 'x', $this->admin);

        try {
            StockVerificationService::submit($verification, $this->operator);
            $this->fail('submitted by non-owner');
        } catch (AuthorizationException) {
        }

        StockVerificationService::submit($verification, $this->admin);
        StockVerificationService::approve($verification->fresh(), $this->admin);

        $this->actingAs($this->operator);
        Livewire::test(ViewStockVerification::class, ['record' => $verification->getKey()])
            ->assertSuccessful()
            ->assertDontSee('300.00');
    }

    public function test_create_form_saves_a_draft(): void
    {
        $this->actingAs($this->operator);

        Livewire::test(CreateStockVerification::class)
            ->fillForm(['lines' => [['item_id' => $this->item->id, 'counted_quantity' => 9, 'reason' => 'Breakage']]])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(1, StockVerification::count());
        $this->assertSame(VerificationStatus::Draft, StockVerification::first()->status);
        $this->assertSame('10.00', $this->balance()->quantity);
    }
}
