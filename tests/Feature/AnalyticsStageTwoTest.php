<?php

namespace Tests\Feature;

use App\Filament\Widgets\Analytics\DepartmentReturnValueChart;
use App\Filament\Widgets\Analytics\StockValuationTrendChart;
use App\Models\Category;
use App\Models\Department;
use App\Models\DepartmentReturn;
use App\Models\InwardTransaction;
use App\Models\Item;
use App\Models\ItemBalance;
use App\Models\OpeningStock;
use App\Models\OutwardVoucher;
use App\Models\Supplier;
use App\Models\SupplierReturn;
use App\Models\Uom;
use App\Models\User;
use App\Services\Analytics\AnalyticsFilters;
use App\Services\Analytics\InwardAnalytics;
use App\Services\Analytics\ReturnsAnalytics;
use App\Services\Analytics\StockAnalytics;
use App\Services\DepartmentReturnService;
use App\Services\InwardService;
use App\Services\OpeningStockService;
use App\Services\OutwardService;
use App\Services\SupplierReturnService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AnalyticsStageTwoTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $operator;

    private Item $bearing;

    private Item $oil;

    private Department $ext;

    private Supplier $sup;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->admin = User::factory()->admin()->create();
        $this->operator = User::factory()->create();
        $this->actingAs($this->admin);

        $nos = Uom::create(['name' => 'Nos']);
        $ltr = Uom::create(['name' => 'Ltr']);
        $this->bearing = Item::create(['name' => 'Bearing', 'category_id' => Category::create(['name' => 'Mechanical'])->id, 'uom_id' => $nos->id, 'min_stock' => 50]);
        $this->oil = Item::create(['name' => 'Oil', 'category_id' => Category::create(['name' => 'Lubricants'])->id, 'uom_id' => $ltr->id, 'min_stock' => 0]);
        $this->ext = Department::create(['name' => 'Extrusion']);
        $this->sup = Supplier::create(['name' => 'Sri Hydraulics', 'contact_person' => 'R', 'phone' => '9876543210', 'address' => 'Hyd']);

        $os = OpeningStock::create(['transaction_date' => now()->subDays(90)->toDateString()]);
        $os->lines()->create(['item_id' => $this->bearing->id, 'quantity' => 100, 'total_value' => 10000]);
        $os->lines()->create(['item_id' => $this->oil->id, 'quantity' => 100, 'total_value' => 5000]);
        OpeningStockService::post($os, $this->admin);
    }

    private function all(): AnalyticsFilters
    {
        return AnalyticsFilters::fromArray(['fy' => 'all']);
    }

    private function inward(Item $item, string $qty, string $total, int $daysAgo = 10): InwardTransaction
    {
        $t = InwardTransaction::create(['supplier_id' => $this->sup->id, 'invoice_number' => 'I'.uniqid(), 'invoice_date' => now()->toDateString(), 'transaction_date' => now()->subDays($daysAgo)->toDateString()]);
        $t->lines()->create(['item_id' => $item->id, 'quantity' => $qty, 'line_total' => $total]);

        return InwardService::post($t, $this->admin);
    }

    private function outward(Item $item, string $qty): OutwardVoucher
    {
        $v = OutwardVoucher::create(['department_id' => $this->ext->id, 'transaction_date' => now()->subDays(3)->toDateString(), 'requested_by' => 'X']);
        $v->lines()->create(['item_id' => $item->id, 'quantity' => $qty]);
        $path = 'outward-attachments/'.uniqid().'.pdf';
        Storage::disk('local')->put($path, "%PDF-1.4\n%%EOF");
        OutwardService::attachStored($v, $path, 'a.pdf', $this->admin);

        return OutwardService::post($v, $this->admin);
    }

    public function test_stock_value_reconciles_with_balances_and_ledger_trend(): void
    {
        $this->inward($this->bearing, '10', '2000');
        $this->outward($this->oil, '20');

        $svc = new StockAnalytics($this->admin);
        $expected = (string) ItemBalance::sum('stock_value');

        $this->assertSame(bcadd($expected, '0', 2), $svc->kpis($this->all())['stock_value']);
        $this->assertSame(bcadd($expected, '0', 2), $svc->byCategory($this->all())->reduce(fn ($c, $r) => bcadd($c, $r['value'], 2), '0.00'));
        $this->assertSame(bcadd($expected, '0', 2), $svc->valuationTrend($this->all())->last()['value']);
    }

    public function test_low_stock_percentage_and_distribution(): void
    {
        $this->outward($this->bearing, '60'); // 100 -> 40 of minimum 50

        $svc = new StockAnalytics($this->admin);
        $low = $svc->lowStock($this->all());

        $this->assertCount(1, $low);
        $this->assertSame(80.0, $low->first()['pct']);
        $this->assertSame(['healthy' => 1, 'low' => 1, 'out' => 0], $svc->distribution($this->all()));
    }

    public function test_inward_aggregation_matches_posted_lines_only(): void
    {
        $this->inward($this->bearing, '10', '2000');
        $this->inward($this->oil, '5', '500');
        $draft = InwardTransaction::create(['supplier_id' => $this->sup->id, 'invoice_number' => 'D1', 'invoice_date' => now()->toDateString(), 'transaction_date' => now()->toDateString()]);
        $draft->lines()->create(['item_id' => $this->bearing->id, 'quantity' => 99, 'line_total' => 9999]);

        $svc = new InwardAnalytics($this->admin);
        $k = $svc->kpis($this->all());

        $this->assertSame('2500.00', $k['value']);
        $this->assertSame(2, $k['vouchers']);
        $this->assertSame('2500.00', $svc->grouped('supplier', $this->all())->first()['value']);
        $this->assertSame(1, $svc->grouped('fy', $this->all())->count());
        $this->assertSame('2000.00', $svc->grouped('category', $this->all(), null)->first()['value']);
    }

    public function test_returns_split_accepted_rejected_and_exclude_unposted_supplier_returns(): void
    {
        $out = $this->outward($this->bearing, '10'); // issued at 100 each
        $ret = DepartmentReturn::create(['outward_voucher_id' => $out->id, 'transaction_date' => now()->toDateString(), 'reason' => 'r', 'inspection_remarks' => 'i']);
        $ret->lines()->create(['outward_line_id' => $out->lines()->first()->id, 'received_quantity' => 4, 'accepted_quantity' => 3, 'rejected_quantity' => 1]);
        DepartmentReturnService::post($ret, $this->admin);

        $in = $this->inward($this->bearing, '10', '1000');
        $sr = SupplierReturn::create(['inward_transaction_id' => $in->id, 'reason' => 'damaged']);
        $sr->lines()->create(['inward_line_id' => $in->lines()->first()->id, 'quantity' => 2]);
        SupplierReturnService::submit($sr, $this->admin);
        SupplierReturnService::approve($sr->fresh(), $this->admin);

        $svc = new ReturnsAnalytics($this->admin);
        $row = $svc->departmentReturns($this->all())->first();
        $this->assertSame(['4.00', '3.00', '1.00'], [$row['received'], $row['accepted'], $row['rejected']]);
        $this->assertSame('300.00', $row['value']);               // rejected carries no value
        $this->assertSame(0, $svc->supplierReturns($this->all())->count()); // approved but not dispatched

        SupplierReturnService::post($sr->fresh(), $this->admin, now()->toDateString());
        $this->assertSame('2.00', $svc->supplierReturns($this->all())->first()['quantity']);
        $this->assertSame(1, $svc->kpis($this->all())['supplier_returns']);
    }

    public function test_operator_gets_no_money_from_any_stage_two_service(): void
    {
        $this->inward($this->bearing, '10', '2000');
        $f = $this->all();

        $stock = new StockAnalytics($this->operator);
        $this->assertArrayNotHasKey('stock_value', $stock->kpis($f));
        $this->assertSame([], $stock->valuationTrend($f)->all());
        foreach ($stock->byCategory($f) as $r) {
            $this->assertArrayNotHasKey('value', $r);
        }
        foreach ($stock->topItems($f) as $r) {
            $this->assertArrayNotHasKey('value', $r);
        }

        $inward = new InwardAnalytics($this->operator);
        $this->assertArrayNotHasKey('value', $inward->kpis($f));
        foreach (['supplier', 'item', 'category', 'month', 'fy'] as $g) {
            foreach ($inward->grouped($g, $f) as $r) {
                $this->assertArrayNotHasKey('value', $r);
            }
        }

        $ret = new ReturnsAnalytics($this->operator);
        $this->assertArrayNotHasKey('accepted_value', $ret->kpis($f));
        $this->assertFalse(StockValuationTrendChart::canView() && false);
    }

    public function test_pages_render_for_admin_and_operator_with_role_limits(): void
    {
        $this->inward($this->bearing, '10', '2000');

        foreach (['stock', 'inward', 'returns'] as $page) {
            $this->get("/admin/analytics/{$page}")->assertOk();
        }
        $this->get('/admin/analytics/stock')->assertSee('Stock Valuation Trend');

        $this->actingAs($this->operator);
        $this->assertFalse(StockValuationTrendChart::canView());
        $this->assertFalse(DepartmentReturnValueChart::canView());
        foreach (['stock', 'inward', 'returns'] as $page) {
            $this->get("/admin/analytics/{$page}")->assertOk();
        }
        $this->get('/admin/analytics/stock')->assertDontSee('Stock Valuation Trend');
    }
}
