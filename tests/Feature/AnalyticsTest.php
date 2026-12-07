<?php

namespace Tests\Feature;

use App\Filament\Pages\ConsumptionAnalysis;
use App\Filament\Pages\ReportsOverview;
use App\Filament\Widgets\Analytics\ConsumptionDetailTable;
use App\Filament\Widgets\Analytics\DepartmentValueChart;
use App\Models\Category;
use App\Models\Department;
use App\Models\DepartmentReturn;
use App\Models\Item;
use App\Models\Machine;
use App\Models\OpeningStock;
use App\Models\OutwardVoucher;
use App\Models\Setting;
use App\Models\Uom;
use App\Models\User;
use App\Services\Analytics\AnalyticsFilters;
use App\Services\Analytics\ConsumptionAnalytics;
use App\Services\ConsumptionReport;
use App\Services\DepartmentReturnService;
use App\Services\OpeningStockService;
use App\Services\OutwardService;
use App\Support\FinancialYear;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class AnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $operator;

    private Department $ext;

    private Department $mould;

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
        $this->ext = Department::create(['name' => 'Extrusion']);
        $this->mould = Department::create(['name' => 'Moulding']);

        $os = OpeningStock::create(['transaction_date' => now()->subDays(90)->toDateString()]);
        $os->lines()->create(['item_id' => $this->bearing->id, 'quantity' => 100, 'total_value' => 10000]); // 100 each
        $os->lines()->create(['item_id' => $this->oil->id, 'quantity' => 100, 'total_value' => 5000]);     // 50 each
        OpeningStockService::post($os, $this->admin);
    }

    private function outward(Department $d, Item $item, string $qty, int $daysAgo = 5, ?Machine $m = null): OutwardVoucher
    {
        $v = OutwardVoucher::create(['department_id' => $d->id, 'transaction_date' => now()->subDays($daysAgo)->toDateString(), 'requested_by' => 'X']);
        $v->lines()->create(['item_id' => $item->id, 'quantity' => $qty, 'machine_id' => $m?->id]);
        $path = 'outward-attachments/'.uniqid().'.pdf';
        Storage::disk('local')->put($path, "%PDF-1.4\n%%EOF");
        OutwardService::attachStored($v, $path, 'a.pdf', $this->admin);

        return OutwardService::post($v, $this->admin);
    }

    private function filters(array $extra = []): AnalyticsFilters
    {
        return AnalyticsFilters::fromArray(['fy' => 'all'] + $extra);
    }

    public function test_department_values_match_the_cost_centre_service_and_are_sorted_high_to_low(): void
    {
        $this->outward($this->ext, $this->bearing, '10');   // 1000
        $this->outward($this->mould, $this->bearing, '30'); // 3000
        $this->outward($this->ext, $this->oil, '20');       // 1000

        $rows = (new ConsumptionAnalytics($this->admin))->grouped('department', $this->filters());

        $this->assertSame(['Moulding', 'Extrusion'], $rows->pluck('label')->all());
        $this->assertSame('3000.00', $rows[0]['net_value']);
        $this->assertSame('2000.00', $rows[1]['net_value']);

        // Same figures as the existing Cost Centre calculation.
        $legacy = ConsumptionReport::run($this->admin, [], 'department')->keyBy('department');
        foreach ($rows as $r) {
            $this->assertSame($legacy[$r['label']]['net_value'], $r['net_value']);
        }
    }

    public function test_accepted_returns_reduce_value_and_quantity_but_rejected_do_not(): void
    {
        $out = $this->outward($this->ext, $this->bearing, '10'); // 1000
        $ret = DepartmentReturn::create(['outward_voucher_id' => $out->id, 'transaction_date' => now()->toDateString(), 'reason' => 'r', 'inspection_remarks' => 'i']);
        $ret->lines()->create(['outward_line_id' => $out->lines()->first()->id, 'received_quantity' => 4, 'accepted_quantity' => 3, 'rejected_quantity' => 1]);
        DepartmentReturnService::post($ret, $this->admin);

        $row = (new ConsumptionAnalytics($this->admin))->grouped('department', $this->filters())->first();

        $this->assertSame('1000.00', $row['outward_value']);
        $this->assertSame('300.00', $row['return_value']);
        $this->assertSame('700.00', $row['net_value']);
        $this->assertSame('7.00', $row['net_qty']);
    }

    public function test_quantities_are_never_summed_across_uoms(): void
    {
        $this->outward($this->ext, $this->bearing, '10'); // Nos
        $this->outward($this->ext, $this->oil, '20');     // Ltr

        $svc = new ConsumptionAnalytics($this->admin);
        $text = $svc->departmentQuantityText($this->filters());
        $this->assertStringContainsString('Nos 10', $text['Extrusion']);
        $this->assertStringContainsString('Ltr 20', $text['Extrusion']);

        $nos = Uom::where('name', 'Nos')->first();
        $rows = $svc->grouped('department', $this->filters(['uom' => $nos->id]));
        $this->assertSame('10.00', $rows->first()['net_qty']);
        $this->assertArrayHasKey($nos->id, $svc->uomOptions($this->filters()));
    }

    public function test_filters_apply_consistently(): void
    {
        $m = Machine::create(['name' => 'Press']);
        $m->syncDepartments([$this->ext->id]);
        $this->outward($this->ext, $this->bearing, '10', 5, $m);
        $this->outward($this->ext, $this->oil, '10', 5);
        $this->outward($this->mould, $this->bearing, '10', 5);

        $svc = new ConsumptionAnalytics($this->admin);
        $this->assertSame('1000.00', $svc->grouped('department', $this->filters(['department' => $this->ext->id, 'machine' => $m->id]))->first()['net_value']);
        $this->assertSame('500.00', $svc->grouped('department', $this->filters(['machine' => 'none', 'department' => $this->ext->id]))->first()['net_value']);
        $this->assertSame(1, $svc->grouped('department', $this->filters(['category' => $this->oil->category_id]))->count());
        $this->assertSame(0, $svc->grouped('department', $this->filters(['from' => now()->toDateString()]))->count());
        $this->assertSame('1000.00', $svc->kpis($this->filters(['department' => $this->ext->id, 'machine' => $m->id]))['net_value']);
    }

    public function test_financial_year_defaults_to_april_and_is_configurable(): void
    {
        [$from, $to] = FinancialYear::range(2025);
        $this->assertSame(['2025-04-01', '2026-03-31'], [$from, $to]);
        $this->assertSame('FY 2025-26', FinancialYear::label(2025));

        Setting::put('fy_start_month', '1');
        $this->assertSame(['2025-01-01', '2025-12-31'], FinancialYear::range(2025));
        Setting::put('fy_start_month', '4');
    }

    public function test_operator_queries_never_return_money(): void
    {
        $this->outward($this->ext, $this->bearing, '10');
        $svc = new ConsumptionAnalytics($this->operator);

        foreach (['department', 'machine', 'item', 'category', 'month'] as $group) {
            foreach ($svc->grouped($group, $this->filters()) as $row) {
                $this->assertArrayNotHasKey('net_value', $row);
                $this->assertArrayNotHasKey('outward_value', $row);
            }
        }
        $this->assertArrayNotHasKey('net_value', $svc->kpis($this->filters()));
        $this->assertArrayNotHasKey('net_value', $svc->detailColumns());
        foreach ($svc->detailQuery($this->filters())->get() as $r) {
            $this->assertArrayNotHasKey('net_value', (array) $r);
        }
    }

    public function test_pages_render_for_both_roles_and_money_chart_is_admin_only(): void
    {
        $this->outward($this->ext, $this->bearing, '10');

        $this->get('/admin/analytics/overview')->assertOk()->assertSee('Stock Value Bridge');
        $this->get('/admin/analytics/consumption')->assertOk()->assertSee('Department-wise Material Consumption Value Analysis');

        $this->actingAs($this->operator);
        $this->assertFalse(DepartmentValueChart::canView());
        $this->get('/admin/analytics/overview')->assertOk()->assertDontSee('Stock Value Bridge');
        $this->get('/admin/analytics/consumption')->assertOk()->assertSee('Department-wise Consumption Quantity');
    }

    public function test_detail_table_lists_rows_with_same_filters(): void
    {
        $this->outward($this->ext, $this->bearing, '10');

        Livewire::test(ConsumptionDetailTable::class, ['pageFilters' => ['fy' => 'all']])->assertSuccessful()->assertSee('Extrusion');
        $this->assertTrue(class_exists(ReportsOverview::class) && class_exists(ConsumptionAnalysis::class));
    }
}
