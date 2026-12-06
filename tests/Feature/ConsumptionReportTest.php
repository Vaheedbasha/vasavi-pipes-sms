<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Department;
use App\Models\DepartmentReturn;
use App\Models\InwardTransaction;
use App\Models\Item;
use App\Models\Machine;
use App\Models\OpeningStock;
use App\Models\OutwardVoucher;
use App\Models\StockVerification;
use App\Models\Supplier;
use App\Models\SupplierReturn;
use App\Models\Uom;
use App\Models\User;
use App\Services\ConsumptionReport;
use App\Services\DepartmentReturnService;
use App\Services\InwardService;
use App\Services\OpeningStockService;
use App\Services\OutwardService;
use App\Services\StockVerificationService;
use App\Services\SupplierReturnService;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ConsumptionReportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $operator;

    private Department $extrusion;

    private Department $moulding;

    private Machine $shared;

    private Item $bearing;

    private Item $oil;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->admin = User::factory()->admin()->create();
        $this->operator = User::factory()->create();
        $this->actingAs($this->admin);

        $mech = Category::create(['name' => 'Mechanical']);
        $lube = Category::create(['name' => 'Lubricants']);
        $nos = Uom::create(['name' => 'Nos']);
        $ltr = Uom::create(['name' => 'Ltr']);
        $this->bearing = Item::create(['name' => 'Bearing', 'category_id' => $mech->id, 'uom_id' => $nos->id, 'min_stock' => 0]);
        $this->oil = Item::create(['name' => 'Oil', 'category_id' => $lube->id, 'uom_id' => $ltr->id, 'min_stock' => 0]);

        $this->extrusion = Department::create(['name' => 'Extrusion']);
        $this->moulding = Department::create(['name' => 'Moulding']);
        $this->shared = Machine::create(['name' => 'Compressor']);
        $this->shared->syncDepartments([$this->extrusion->id, $this->moulding->id]);

        // Opening stock: bearing 100 @ 10000 (100 each), oil 100 @ 5000 (50 each).
        $os = OpeningStock::create(['transaction_date' => now()->subDays(60)->toDateString()]);
        $os->lines()->create(['item_id' => $this->bearing->id, 'quantity' => 100, 'total_value' => 10000]);
        $os->lines()->create(['item_id' => $this->oil->id, 'quantity' => 100, 'total_value' => 5000]);
        OpeningStockService::post($os, $this->admin);
    }

    private function outward(Department $dept, array $lines, ?Machine $machine = null, int $daysAgo = 5): OutwardVoucher
    {
        $voucher = OutwardVoucher::create(['department_id' => $dept->id, 'transaction_date' => now()->subDays($daysAgo)->toDateString(), 'requested_by' => 'X']);
        foreach ($lines as [$item, $qty]) {
            $voucher->lines()->create(['item_id' => $item->id, 'quantity' => $qty, 'machine_id' => $machine?->id]);
        }
        $path = 'outward-attachments/'.uniqid().'.pdf';
        Storage::disk('local')->put($path, "%PDF-1.4\n%%EOF");
        OutwardService::attachStored($voucher, $path, 'a.pdf', $this->admin);

        return OutwardService::post($voucher, $this->admin);
    }

    private function row(string $group, array $filters, callable $match): ?array
    {
        return ConsumptionReport::run($this->admin, $filters, $group)->first($match);
    }

    public function test_consumption_is_outward_value_by_department_and_machine_with_not_specified_bucket(): void
    {
        $this->outward($this->extrusion, [[$this->bearing, 10]], $this->shared); // 1000
        $this->outward($this->extrusion, [[$this->oil, 20]]);                    // 1000, no machine
        $this->outward($this->moulding, [[$this->bearing, 5]], $this->shared);   // 500

        $rows = ConsumptionReport::run($this->admin, [], 'department_machine');

        $extShared = $rows->first(fn ($r) => $r['department'] === 'Extrusion' && $r['machine'] === 'Compressor');
        $extNone = $rows->first(fn ($r) => $r['department'] === 'Extrusion' && $r['machine'] === ConsumptionReport::NOT_SPECIFIED);
        $mouldShared = $rows->first(fn ($r) => $r['department'] === 'Moulding' && $r['machine'] === 'Compressor');

        $this->assertSame('1000.00', $extShared['net_value']);
        $this->assertSame('1000.00', $extNone['net_value']);
        // Shared machine allocations stay inside each Department.
        $this->assertSame('500.00', $mouldShared['net_value']);
        $this->assertSame(3, $rows->count());

        $byDept = ConsumptionReport::run($this->admin, [], 'department');
        $this->assertSame('2000.00', $byDept->first(fn ($r) => $r['department'] === 'Extrusion')['net_value']);
    }

    public function test_accepted_returns_reduce_consumption_at_original_value_and_rejected_do_not(): void
    {
        $outward = $this->outward($this->extrusion, [[$this->bearing, 10]], $this->shared); // 1000

        $return = DepartmentReturn::create(['outward_voucher_id' => $outward->id, 'transaction_date' => now()->toDateString(), 'reason' => 'r', 'inspection_remarks' => 'i']);
        $return->lines()->create(['outward_line_id' => $outward->lines()->first()->id, 'received_quantity' => 4, 'accepted_quantity' => 3, 'rejected_quantity' => 1]);
        DepartmentReturnService::post($return, $this->admin);

        $row = $this->row('department', [], fn ($r) => $r['department'] === 'Extrusion');
        $this->assertSame('1000.00', $row['outward_value']);
        $this->assertSame('300.00', $row['return_value']); // 3 accepted x original 100; rejected excluded
        $this->assertSame('700.00', $row['net_value']);
    }

    public function test_reversed_vouchers_and_returns_are_excluded(): void
    {
        $outward = $this->outward($this->extrusion, [[$this->bearing, 10]]);
        $reversed = $this->outward($this->extrusion, [[$this->bearing, 5]]);
        OutwardService::reverse($reversed->fresh(), $this->admin, 'wrong');

        $return = DepartmentReturn::create(['outward_voucher_id' => $outward->id, 'transaction_date' => now()->toDateString(), 'reason' => 'r', 'inspection_remarks' => 'i']);
        $return->lines()->create(['outward_line_id' => $outward->lines()->first()->id, 'received_quantity' => 2, 'accepted_quantity' => 2, 'rejected_quantity' => 0]);
        DepartmentReturnService::post($return, $this->admin);
        DepartmentReturnService::reverse($return->fresh(), $this->admin, 'in error');

        $row = $this->row('department', [], fn ($r) => $r['department'] === 'Extrusion');
        $this->assertSame('1000.00', $row['net_value']);
    }

    public function test_opening_stock_inward_supplier_returns_and_adjustments_are_not_consumption(): void
    {
        $supplier = Supplier::create(['name' => 'S', 'contact_person' => 'R', 'phone' => '9876543210', 'address' => 'Hyd']);
        $inward = InwardTransaction::create(['supplier_id' => $supplier->id, 'invoice_number' => 'I1', 'invoice_date' => now()->toDateString(), 'transaction_date' => now()->toDateString()]);
        $inward->lines()->create(['item_id' => $this->bearing->id, 'quantity' => 10, 'line_total' => 1500]);
        InwardService::post($inward, $this->admin);

        $sr = SupplierReturn::create(['inward_transaction_id' => $inward->id, 'reason' => 'bad']);
        $sr->lines()->create(['inward_line_id' => $inward->lines()->first()->id, 'quantity' => 2]);
        SupplierReturnService::submit($sr, $this->admin);
        SupplierReturnService::approve($sr->fresh(), $this->admin);
        SupplierReturnService::post($sr->fresh(), $this->admin);

        $sv = StockVerification::create(['count_date' => now()->toDateString()]);
        $sv->lines()->create(['item_id' => $this->oil->id, 'counted_quantity' => 90, 'reason' => 'loss']);
        StockVerificationService::submit($sv, $this->admin);
        StockVerificationService::approve($sv->fresh(), $this->admin);

        $this->assertCount(0, ConsumptionReport::run($this->admin, [], 'department'));
    }

    public function test_filters_by_period_item_category_department_and_machine(): void
    {
        $this->outward($this->extrusion, [[$this->bearing, 10]], $this->shared, daysAgo: 40);   // 1000, old
        $this->outward($this->extrusion, [[$this->oil, 20]], null, daysAgo: 3);                  // 1000, recent
        $this->outward($this->moulding, [[$this->bearing, 5]], $this->shared, daysAgo: 3);       // 500

        $recent = ['from' => now()->subDays(10)->toDateString(), 'to' => now()->toDateString()];
        $this->assertSame('1500.00', ConsumptionReport::totals(ConsumptionReport::run($this->admin, $recent, 'department'))['net_value']);
        $this->assertSame('1000.00', ConsumptionReport::totals(ConsumptionReport::run($this->admin, $recent + ['category_id' => $this->oil->category_id], 'department'))['net_value']);
        $this->assertSame('500.00', ConsumptionReport::totals(ConsumptionReport::run($this->admin, ['item_id' => $this->bearing->id, 'department_id' => $this->moulding->id], 'item'))['net_value']);
        $this->assertSame('1000.00', ConsumptionReport::totals(ConsumptionReport::run($this->admin, $recent + ['machine_id' => 'none'], 'item'))['net_value']);
        $this->assertSame('1500.00', ConsumptionReport::totals(ConsumptionReport::run($this->admin, ['machine_id' => (string) $this->shared->id], 'machine'))['net_value']);

        $months = ConsumptionReport::run($this->admin, [], 'month');
        $this->assertSame('2500.00', ConsumptionReport::totals($months)['net_value']);
    }

    public function test_a_later_return_reduces_the_period_in_which_it_is_received(): void
    {
        $outward = $this->outward($this->extrusion, [[$this->bearing, 10]], null, daysAgo: 40); // 1000 in the past
        $return = DepartmentReturn::create(['outward_voucher_id' => $outward->id, 'transaction_date' => now()->toDateString(), 'reason' => 'r', 'inspection_remarks' => 'i']);
        $return->lines()->create(['outward_line_id' => $outward->lines()->first()->id, 'received_quantity' => 2, 'accepted_quantity' => 2, 'rejected_quantity' => 0]);
        DepartmentReturnService::post($return, $this->admin);

        $recent = ['from' => now()->subDays(10)->toDateString()];
        $this->assertSame('-200.00', ConsumptionReport::totals(ConsumptionReport::run($this->admin, $recent, 'department'))['net_value']);
        $this->assertSame('800.00', ConsumptionReport::totals(ConsumptionReport::run($this->admin, [], 'department'))['net_value']);
    }

    public function test_stores_operator_is_refused(): void
    {
        $this->expectException(AuthorizationException::class);
        ConsumptionReport::run($this->operator, [], 'department');
    }

    public function test_financial_year_starts_on_first_april(): void
    {
        $this->assertSame('2026-04-01', ConsumptionReport::financialYearStart(CarbonImmutable::parse('2026-12-06'))->toDateString());
        $this->assertSame('2025-04-01', ConsumptionReport::financialYearStart(CarbonImmutable::parse('2026-03-31'))->toDateString());
    }
}
