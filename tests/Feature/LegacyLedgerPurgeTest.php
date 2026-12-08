<?php

namespace Tests\Feature;

use App\Enums\MovementType;
use App\Models\Category;
use App\Models\Department;
use App\Models\InwardTransaction;
use App\Models\Item;
use App\Models\ItemBalance;
use App\Models\OutwardVoucher;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\Uom;
use App\Models\User;
use App\Services\InwardService;
use App\Services\LegacyLedgerPurge;
use App\Services\OutwardService;
use App\Services\StockLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LegacyLedgerPurgeTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Item $item;

    private Department $dept;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
        $this->dept = Department::create(['name' => 'Extrusion']);
        $this->item = Item::create(['name' => 'Bearing', 'category_id' => Category::create(['name' => 'Mech'])->id, 'uom_id' => Uom::create(['name' => 'Nos'])->id, 'min_stock' => 0]);
    }

    private function inward(string $qty, string $total): void
    {
        $supplier = Supplier::create(['name' => 'S'.random_int(1, 99999), 'contact_person' => 'R', 'phone' => '9876543210', 'address' => 'Hyd']);
        $inward = InwardTransaction::create(['supplier_id' => $supplier->id, 'invoice_number' => 'I'.random_int(1000, 999999), 'invoice_date' => now()->toDateString(), 'transaction_date' => now()->toDateString()]);
        $inward->lines()->create(['item_id' => $this->item->id, 'quantity' => $qty, 'line_total' => $total]);
        InwardService::post($inward, $this->admin);
    }

    /** A row as the removed modules used to post it. */
    private function legacy(MovementType $type, string $qty, string $total): void
    {
        DB::transaction(fn () => StockLedger::receive($this->item, $type, $this->dept, now()->toDateString(), $qty, $total, $this->admin, 'legacy'));
    }

    private function outward(string $qty): OutwardVoucher
    {
        $voucher = OutwardVoucher::create(['department_id' => $this->dept->id, 'transaction_date' => now()->toDateString(), 'requested_by' => 'Ramesh']);
        $voucher->lines()->create(['item_id' => $this->item->id, 'quantity' => $qty]);
        $path = 'outward-attachments/'.uniqid().'.pdf';
        Storage::disk('local')->put($path, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
        OutwardService::attachStored($voucher, $path, 'slip.pdf', $this->admin);

        return OutwardService::post($voucher, $this->admin);
    }

    private function legacyCount(): int
    {
        return StockMovement::query()->whereIn('movement_type', LegacyLedgerPurge::LEGACY_TYPES)->count();
    }

    public function test_it_rebuilds_stock_cost_and_outward_values_without_the_legacy_rows(): void
    {
        $this->inward('10', '1000.00');                          // WAC 100
        $this->legacy(MovementType::Adjustment, '5', '600.00');  // qty 15, value 1600
        $voucher = $this->outward('4');                          // issued at 1600/15

        $this->assertSame(1, $this->legacyCount());

        $dry = LegacyLedgerPurge::run(false);
        $this->assertFalse($dry['applied']);
        $this->assertSame(1, $this->legacyCount(), 'a dry run changes nothing');

        $result = LegacyLedgerPurge::run(true);
        $this->assertTrue($result['applied']);
        $this->assertSame(0, $this->legacyCount());

        $balance = ItemBalance::find($this->item->id);
        $this->assertSame('6.00', $balance->quantity);
        $this->assertEquals(600, (float) $balance->stock_value);
        $this->assertEquals(100, (float) $balance->wac);

        $issue = StockMovement::query()->where('movement_type', 'outward')->first();
        $this->assertEquals(-400, (float) $issue->value_change);
        $this->assertEquals(100, (float) $issue->unit_cost);
        $this->assertEquals(400, (float) $voucher->lines()->first()->fresh()->issue_value);

        $derived = StockLedger::derive($this->item);
        $this->assertSame('6.00', $derived['quantity']);
        $this->assertEquals(600, (float) $derived['stock_value']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'ledger.legacy_purged']);
    }

    public function test_it_refuses_when_an_outward_would_lose_its_stock_and_changes_nothing(): void
    {
        $this->inward('2', '200.00');
        $this->legacy(MovementType::DepartmentReturn, '3', '300.00'); // the only reason 4 can be issued
        $this->outward('4');

        $result = LegacyLedgerPurge::run(true);

        $this->assertTrue($result['blocked']);
        $this->assertFalse($result['applied']);
        $this->assertCount(1, $result['uncovered']);
        $this->assertSame(1, $this->legacyCount());
        $this->assertSame(1, OutwardVoucher::query()->count());
        $this->assertSame('1.00', ItemBalance::find($this->item->id)->quantity);
    }

    public function test_drop_uncovered_removes_only_that_outward_and_reports_it(): void
    {
        $this->inward('2', '200.00');
        $this->legacy(MovementType::DepartmentReturn, '3', '300.00');
        $voucher = $this->outward('4');

        $result = LegacyLedgerPurge::run(true, true);

        $this->assertTrue($result['applied']);
        $this->assertSame(1, $result['dropped_lines']);
        $this->assertSame([$voucher->code], $result['removed_vouchers']);
        $this->assertSame(0, OutwardVoucher::query()->count());
        $this->assertSame(0, $this->legacyCount());

        $balance = ItemBalance::find($this->item->id);
        $this->assertSame('2.00', $balance->quantity);
        $this->assertEquals(200, (float) $balance->stock_value);
        $this->assertSame('2.00', StockLedger::derive($this->item)['quantity']);
    }

    public function test_the_command_is_a_dry_run_unless_forced_and_is_a_no_op_on_a_clean_ledger(): void
    {
        $this->inward('10', '1000.00');
        $this->artisan('sms:purge-legacy-ledger')->expectsOutputToContain('Nothing to do')->assertSuccessful();

        $this->legacy(MovementType::SupplierReturn, '1', '100.00');
        $this->artisan('sms:purge-legacy-ledger')->expectsOutputToContain('Dry run')->assertSuccessful();
        $this->assertSame(1, $this->legacyCount());
    }
}
