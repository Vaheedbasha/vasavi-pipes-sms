<?php

namespace Tests\Feature;

use App\Enums\MovementType;
use App\Enums\VoucherStatus;
use App\Exceptions\StockException;
use App\Filament\Resources\OutwardVouchers\Pages\CreateOutwardVoucher;
use App\Filament\Resources\OutwardVouchers\Pages\ViewOutwardVoucher;
use App\Models\Category;
use App\Models\Department;
use App\Models\InwardTransaction;
use App\Models\Item;
use App\Models\ItemBalance;
use App\Models\Machine;
use App\Models\OutwardAttachment;
use App\Models\OutwardVoucher;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\Uom;
use App\Models\User;
use App\Services\InwardService;
use App\Services\OutwardService;
use App\Services\StockLedger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use LogicException;
use Tests\TestCase;

class OutwardTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $operator;

    private Department $dept;

    private Department $otherDept;

    private Machine $machine;

    private Category $category;

    private Uom $uom;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->admin = User::factory()->admin()->create();
        $this->operator = User::factory()->create();
        $this->actingAs($this->admin);
        $this->category = Category::create(['name' => 'Mech']);
        $this->uom = Uom::create(['name' => 'Nos']);
        $this->dept = Department::create(['name' => 'Extrusion']);
        $this->otherDept = Department::create(['name' => 'Moulding']);
        $this->machine = Machine::create(['name' => 'Extruder 1']);
        $this->machine->syncDepartments([$this->dept->id]);
    }

    private function item(string $name = 'Bearing'): Item
    {
        return Item::create(['name' => $name, 'category_id' => $this->category->id, 'uom_id' => $this->uom->id, 'min_stock' => 0]);
    }

    /** Put stock on hand through a real posted Inward. */
    private function stock(Item $item, string $qty, string $total): void
    {
        $supplier = Supplier::create(['name' => 'S'.random_int(1, 99999), 'contact_person' => 'R', 'phone' => '9876543210', 'address' => 'Hyd']);
        $inward = InwardTransaction::create([
            'supplier_id' => $supplier->id, 'invoice_number' => 'I'.random_int(1000, 999999),
            'invoice_date' => now()->toDateString(), 'transaction_date' => now()->toDateString(),
        ]);
        $inward->lines()->create(['item_id' => $item->id, 'quantity' => $qty, 'line_total' => $total]);
        InwardService::post($inward, $this->admin);
    }

    private function pdf(): string
    {
        $path = 'outward-attachments/'.uniqid().'.pdf';
        Storage::disk('local')->put($path, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");

        return $path;
    }

    /** @param array<int, array{0: Item, 1: string}> $lines */
    private function draft(array $lines, bool $attach = true, ?User $as = null, ?Department $dept = null, ?Machine $machine = null): OutwardVoucher
    {
        $user = $as ?? $this->admin;
        $this->actingAs($user);
        $voucher = OutwardVoucher::create([
            'department_id' => ($dept ?? $this->dept)->id,
            'transaction_date' => now()->toDateString(),
            'requested_by' => 'Ramesh (Shift A)',
        ]);

        foreach ($lines as [$item, $qty]) {
            $voucher->lines()->create(['item_id' => $item->id, 'quantity' => $qty, 'machine_id' => $machine?->id]);
        }

        if ($attach) {
            OutwardService::attachStored($voucher, $this->pdf(), 'slip.pdf', $user);
        }

        return $voucher;
    }

    private function balance(Item $item): ItemBalance
    {
        return ItemBalance::findOrFail($item->id);
    }

    public function test_draft_does_not_affect_stock_and_issued_by_is_the_user(): void
    {
        $item = $this->item();
        $this->stock($item, '10', '1000');
        $voucher = $this->draft([[$item, '4']], as: $this->operator);

        $this->assertSame(VoucherStatus::Draft, $voucher->status);
        $this->assertMatchesRegularExpression('/^OUT-\d{4}$/', $voucher->code);
        $this->assertSame($this->operator->id, $voucher->created_by);
        $this->assertSame('10.00', $this->balance($item)->quantity);
    }

    public function test_posting_issues_at_wac_and_snapshots_value(): void
    {
        $item = $this->item();
        $this->stock($item, '10', '1000'); // WAC 100
        $voucher = $this->draft([[$item, '4']], machine: $this->machine);

        OutwardService::post($voucher, $this->operator->isAdmin() ? $this->operator : $this->admin);

        $voucher->refresh();
        $this->assertSame(VoucherStatus::Posted, $voucher->status);
        $this->assertSame('6.00', $this->balance($item)->quantity);
        $line = $voucher->lines()->first();
        $this->assertSame('100.000000', $line->unit_cost);
        $this->assertSame('400.000000', $line->issue_value);
        $this->assertSame($this->uom->id, $line->uom_id);

        $m = StockMovement::find($line->stock_movement_id);
        $this->assertSame(MovementType::Outward, $m->movement_type);
        $this->assertSame('4.00', $m->quantity_out);
        $this->assertDatabaseHas('audit_logs', ['action' => 'outwardvoucher.posted', 'subject_id' => $voucher->id]);

        // A later, dearer receipt must not change the historical issue value.
        $this->stock($item, '10', '5000');
        $this->assertSame('400.000000', $line->fresh()->issue_value);
    }

    public function test_insufficient_stock_blocks_whole_voucher_atomically(): void
    {
        $a = $this->item('A');
        $b = $this->item('B');
        $this->stock($a, '10', '100');
        $this->stock($b, '2', '20');
        $voucher = $this->draft([[$a, '5'], [$b, '3']]);

        try {
            OutwardService::post($voucher, $this->admin);
            $this->fail('Expected StockException');
        } catch (StockException $e) {
            $this->assertStringContainsString('Insufficient stock', $e->getMessage());
        }

        $this->assertSame(VoucherStatus::Draft, $voucher->fresh()->status);
        $this->assertSame('10.00', $this->balance($a)->quantity);
        $this->assertNull($voucher->lines()->first()->unit_cost);
    }

    public function test_two_lines_of_the_same_item_cannot_overdraw(): void
    {
        $item = $this->item();
        $this->stock($item, '10', '100');
        $voucher = $this->draft([[$item, '6'], [$item, '6']]);

        $this->expectException(StockException::class);
        OutwardService::post($voucher, $this->admin);
    }

    public function test_attachment_is_mandatory_to_post(): void
    {
        $item = $this->item();
        $this->stock($item, '10', '100');
        $voucher = $this->draft([[$item, '1']], attach: false);

        $this->expectException(StockException::class);
        $this->expectExceptionMessage('attachment is mandatory');
        OutwardService::post($voucher, $this->admin);
    }

    public function test_attachment_type_is_checked_on_content_not_extension(): void
    {
        $voucher = $this->draft([[$this->item(), '1']], attach: false);
        Storage::disk('local')->put('outward-attachments/evil.pdf', '<?php echo 1;');

        try {
            OutwardService::attachStored($voucher, 'outward-attachments/evil.pdf', 'evil.pdf', $this->admin);
            $this->fail('Expected StockException');
        } catch (StockException $e) {
            $this->assertStringContainsString('PDF, JPG or PNG', $e->getMessage());
        }

        $this->assertSame(0, $voucher->attachments()->count());
        Storage::disk('local')->assertMissing('outward-attachments/evil.pdf');
    }

    public function test_department_is_mandatory(): void
    {
        $this->expectException(QueryException::class);
        OutwardVoucher::create(['transaction_date' => now()->toDateString(), 'requested_by' => 'X']);
    }

    public function test_machine_must_belong_to_the_voucher_department(): void
    {
        $item = $this->item();
        $this->stock($item, '10', '100');

        // Database-level guard (composite FK): machine is only linked to Extrusion.
        $voucher = $this->draft([[$item, '1']], dept: $this->otherDept);
        $this->expectException(QueryException::class);
        $voucher->lines()->create(['item_id' => $item->id, 'quantity' => 1, 'machine_id' => $this->machine->id]);
    }

    public function test_machine_is_optional(): void
    {
        $item = $this->item();
        $this->stock($item, '10', '100');
        $voucher = $this->draft([[$item, '1']]);

        OutwardService::post($voucher, $this->admin);
        $this->assertNull($voucher->lines()->first()->machine_id);
    }

    public function test_machine_association_with_outward_history_cannot_be_removed(): void
    {
        $item = $this->item();
        $this->stock($item, '10', '100');
        $this->draft([[$item, '1']], machine: $this->machine);
        $this->machine->syncDepartments([$this->dept->id, $this->otherDept->id]); // adding is fine

        $this->expectException(\InvalidArgumentException::class);
        $this->machine->syncDepartments([$this->otherDept->id]);
    }

    public function test_posted_voucher_and_lines_are_immutable(): void
    {
        $item = $this->item();
        $this->stock($item, '10', '100');
        $voucher = $this->draft([[$item, '1']]);
        OutwardService::post($voucher, $this->admin);
        $voucher->refresh();

        try {
            $voucher->update(['requested_by' => 'Someone else']);
            $this->fail('voucher edit allowed');
        } catch (LogicException) {
        }

        $this->expectException(LogicException::class);
        $voucher->lines()->first()->update(['quantity' => 5]);
    }

    public function test_only_admin_can_reverse_and_value_returns_exactly(): void
    {
        $item = $this->item();
        $this->stock($item, '3', '100'); // WAC 33.333333
        $voucher = $this->draft([[$item, '3']], as: $this->operator);
        OutwardService::post($voucher, $this->operator);
        $this->assertSame('0.00', $this->balance($item)->quantity);
        $this->assertSame('0.000000', $this->balance($item)->stock_value);

        try {
            OutwardService::reverse($voucher->fresh(), $this->operator, 'oops');
            $this->fail('operator reversed');
        } catch (AuthorizationException) {
        }

        OutwardService::reverse($voucher->fresh(), $this->admin, 'Issued to wrong department');

        $this->assertSame(VoucherStatus::Reversed, $voucher->fresh()->status);
        $this->assertSame('3.00', $this->balance($item)->quantity);
        $this->assertSame('100.000000', $this->balance($item)->stock_value);
        $this->assertSame(StockLedger::derive($item)['quantity'], $this->balance($item)->quantity);
        $this->assertSame(1, StockMovement::where('movement_type', MovementType::Outward->value)->count());
        $this->assertSame(1, StockMovement::where('movement_type', MovementType::Reversal->value)->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'outwardvoucher.reversed']);
    }

    public function test_reversal_requires_a_reason(): void
    {
        $item = $this->item();
        $this->stock($item, '3', '30');
        $voucher = $this->draft([[$item, '1']]);
        OutwardService::post($voucher, $this->admin);

        $this->expectException(StockException::class);
        OutwardService::reverse($voucher->fresh(), $this->admin, '  ');
    }

    public function test_cannot_post_twice(): void
    {
        $item = $this->item();
        $this->stock($item, '10', '100');
        $voucher = $this->draft([[$item, '1']]);
        OutwardService::post($voucher, $this->admin);

        $this->expectException(AuthorizationException::class);
        OutwardService::post($voucher->fresh(), $this->admin);
    }

    public function test_operator_cannot_post_another_users_draft(): void
    {
        $item = $this->item();
        $this->stock($item, '10', '100');
        $voucher = $this->draft([[$item, '1']], as: $this->admin);

        $this->expectException(AuthorizationException::class);
        OutwardService::post($voucher, $this->operator);
    }

    public function test_attachment_download_is_authorised(): void
    {
        $voucher = $this->draft([[$this->item(), '1']]);
        $attachment = $voucher->attachments()->first();

        auth()->logout();
        $this->get(route('outward-attachments.show', $attachment))->assertForbidden();

        $this->actingAs($this->operator)
            ->get(route('outward-attachments.show', $attachment))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->actingAs(User::factory()->create(['is_active' => false]))
            ->get(route('outward-attachments.show', $attachment))
            ->assertForbidden();
    }

    public function test_operator_view_page_does_not_expose_cost(): void
    {
        $item = $this->item();
        $this->stock($item, '10', '777');
        $voucher = $this->draft([[$item, '2']]);
        OutwardService::post($voucher, $this->admin);

        $this->actingAs($this->operator);
        Livewire::test(ViewOutwardVoucher::class, ['record' => $voucher->getKey()])
            ->assertSuccessful()
            ->assertDontSee('155.4')
            ->assertDontSee('77.7');

        $this->actingAs($this->admin);
        Livewire::test(ViewOutwardVoucher::class, ['record' => $voucher->getKey()])
            ->assertSuccessful();
    }

    public function test_deleting_a_draft_removes_its_private_files(): void
    {
        $voucher = $this->draft([[$this->item(), '1']]);
        $path = $voucher->attachments()->value('path');
        Storage::disk('local')->assertExists($path);

        $voucher->delete();

        Storage::disk('local')->assertMissing($path);
        $this->assertSame(0, OutwardAttachment::count());
    }

    public function test_create_form_saves_a_draft_with_uploaded_attachment(): void
    {
        $item = $this->item();
        $this->actingAs($this->operator);

        Livewire::test(CreateOutwardVoucher::class)
            ->fillForm([
                'department_id' => $this->dept->id,
                'requested_by' => 'Suresh',
                'new_attachments' => [UploadedFile::fake()->create('slip.pdf', 100, 'application/pdf')],
                'lines' => [['item_id' => $item->id, 'quantity' => 2, 'machine_id' => $this->machine->id]],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $voucher = OutwardVoucher::firstOrFail();
        $this->assertSame($this->operator->id, $voucher->created_by);
        $this->assertSame(VoucherStatus::Draft, $voucher->status);
        $this->assertSame(1, $voucher->lines()->count());
        $this->assertSame(1, $voucher->attachments()->count());
        $this->assertSame('slip.pdf', $voucher->attachments()->first()->original_name);
    }

    public function test_create_form_rejects_a_machine_from_another_department(): void
    {
        $item = $this->item();
        $this->actingAs($this->operator);

        Livewire::test(CreateOutwardVoucher::class)
            ->fillForm([
                'department_id' => $this->otherDept->id,
                'requested_by' => 'Suresh',
                'lines' => [['item_id' => $item->id, 'quantity' => 2, 'machine_id' => $this->machine->id]],
            ])
            ->call('create')
            ->assertHasFormErrors();

        $this->assertSame(0, OutwardVoucher::count());
    }
}
