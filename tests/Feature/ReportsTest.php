<?php

namespace Tests\Feature;

use App\Filament\Pages\ReportViewer;
use App\Models\Category;
use App\Models\Department;
use App\Models\Item;
use App\Models\OpeningStock;
use App\Models\OutwardVoucher;
use App\Models\Uom;
use App\Models\User;
use App\Reports\ReportRegistry;
use App\Services\OpeningStockService;
use App\Services\OutwardService;
use App\Services\ReportExporter;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class ReportsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $operator;

    private Item $bearing;

    private Item $oil;

    private Department $extrusion;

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
        $this->bearing = Item::create(['name' => 'Bearing', 'category_id' => $mech->id, 'uom_id' => $nos->id, 'min_stock' => 50]);
        $this->oil = Item::create(['name' => 'Oil', 'category_id' => $lube->id, 'uom_id' => $nos->id, 'min_stock' => 0]);
        $this->extrusion = Department::create(['name' => 'Extrusion']);

        $os = OpeningStock::create(['transaction_date' => now()->subDays(60)->toDateString()]);
        $os->lines()->create(['item_id' => $this->bearing->id, 'quantity' => 100, 'total_value' => 10000]);
        $os->lines()->create(['item_id' => $this->oil->id, 'quantity' => 100, 'total_value' => 5000]);
        OpeningStockService::post($os, $this->admin);

        $voucher = OutwardVoucher::create(['department_id' => $this->extrusion->id, 'transaction_date' => now()->subDays(5)->toDateString(), 'requested_by' => 'X']);
        $voucher->lines()->create(['item_id' => $this->bearing->id, 'quantity' => 60]);
        $path = 'outward-attachments/'.uniqid().'.pdf';
        Storage::disk('local')->put($path, "%PDF-1.4\n%%EOF");
        OutwardService::attachStored($voucher, $path, 'a.pdf', $this->admin);
        OutwardService::post($voucher, $this->admin);
    }

    public function test_current_stock_report_filters_and_low_stock(): void
    {
        $report = ReportRegistry::find('current-stock');

        $all = $report->paginate($this->admin, [], null, null, 'asc', 1, 25);
        $this->assertSame(2, $all->total());

        $low = $report->paginate($this->admin, ['low_stock' => true], null, null, 'asc', 1, 25);
        $this->assertSame(1, $low->total());
        $this->assertSame('Bearing', $low->items()[0]['name']);
        $this->assertSame('40.00', number_format((float) $low->items()[0]['quantity'], 2, '.', ''));

        $search = $report->paginate($this->admin, [], 'oil', null, 'asc', 1, 25);
        $this->assertSame(1, $search->total());
    }

    public function test_operator_never_receives_money_columns(): void
    {
        foreach (ReportRegistry::availableTo($this->operator) as $report) {
            $columns = $report->columns($this->operator);
            foreach ($columns as $def) {
                $this->assertNotSame('money', $def['type'], "{$report->key()} exposes money to Operator");
            }

            $rows = $report->paginate($this->operator, [], null, null, 'asc', 1, 5)->items();
            foreach ($rows as $row) {
                $this->assertSame(array_keys($columns), array_keys($row));
            }
        }

        $adminCols = ReportRegistry::find('current-stock')->columns($this->admin);
        $this->assertArrayHasKey('stock_value', $adminCols);
        $this->assertArrayNotHasKey('stock_value', ReportRegistry::find('current-stock')->columns($this->operator));
    }

    public function test_consumption_reports_are_admin_only(): void
    {
        $keys = ReportRegistry::availableTo($this->operator)->map->key()->all();
        $this->assertNotContains('department-consumption', $keys);
        $this->assertContains('current-stock', $keys);

        $this->expectException(AuthorizationException::class);
        ReportRegistry::find('department-consumption')->paginate($this->operator, [], null, null, 'asc', 1, 25);
    }

    public function test_outward_report_filters_by_department_and_period(): void
    {
        $report = ReportRegistry::find('outward');

        $this->assertSame(1, $report->paginate($this->admin, ['department_id' => $this->extrusion->id], null, null, 'asc', 1, 25)->total());
        $this->assertSame(0, $report->paginate($this->admin, ['from' => now()->toDateString()], null, null, 'asc', 1, 25)->total());
        $this->assertSame(1, $report->paginate($this->admin, ['machine_id' => 'none'], null, null, 'asc', 1, 25)->total());
    }

    public function test_ledger_report_lists_movements_and_search_escapes_wildcards(): void
    {
        $report = ReportRegistry::find('stock-ledger');

        $this->assertSame(3, $report->paginate($this->admin, [], null, null, 'asc', 1, 25)->total());
        $this->assertSame(0, $report->paginate($this->admin, [], '%', null, 'asc', 1, 25)->total());
    }

    public function test_month_and_financial_year_groupings(): void
    {
        $month = ReportRegistry::find('month-wise-consumption')->paginate($this->admin, [], null, null, 'asc', 1, 25);
        $this->assertSame(1, $month->total());
        $this->assertSame(now()->subDays(5)->format('F'), $month->items()[0]['period']);

        $fy = ReportRegistry::find('financial-year-consumption')->paginate($this->admin, [], null, null, 'asc', 1, 25);
        $this->assertStringStartsWith('FY ', $fy->items()[0]['period']);
        $this->assertSame('6000.00', $fy->items()[0]['net_value']);
    }

    public function test_every_report_runs_for_admin(): void
    {
        foreach (ReportRegistry::all() as $report) {
            $this->assertNotNull($report->paginate($this->admin, [], null, null, 'asc', 1, 10), $report->key());
        }
    }

    public function test_pages_render_and_respect_roles(): void
    {
        $this->get('/admin/reports')->assertOk()->assertSee('Current Stock')->assertSee('Department Consumption');
        $this->get('/admin/reports/current-stock')->assertOk();
        $this->get('/admin/reports/nope')->assertNotFound();

        Livewire::test(ReportViewer::class, ['report' => 'outward'])->assertSuccessful();

        $this->actingAs($this->operator);
        $this->get('/admin/reports')->assertOk()->assertDontSee('Department Consumption');
        $this->get('/admin/reports/current-stock')->assertOk();
        $this->get('/admin/reports/department-consumption')->assertForbidden();
    }

    public function test_xlsx_export_for_admin_has_money_and_is_audited(): void
    {
        $file = ReportExporter::export(ReportRegistry::find('current-stock'), $this->admin, 'xlsx');

        $this->assertStringStartsWith('PK', $file['content']);
        $path = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($path, $file['content']);
        $sheet = IOFactory::load($path)->getActiveSheet();
        @unlink($path);
        $headers = array_column($sheet->rangeToArray('A5:J5'), 0);
        $this->assertContains('Stock value', $sheet->rangeToArray('A5:J5')[0]);
        $this->assertSame(2, $sheet->getHighestRow() - 5);
        $this->assertDatabaseHas('audit_logs', ['action' => 'report.exported']);
    }

    public function test_operator_export_contains_no_money_and_filtered_export_respects_filters(): void
    {
        $file = ReportExporter::export(ReportRegistry::find('current-stock'), $this->operator, 'xlsx', ['low_stock' => true], null);
        $path = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($path, $file['content']);
        $sheet = IOFactory::load($path)->getActiveSheet();
        @unlink($path);

        $this->assertNotContains('Stock value', $sheet->rangeToArray('A5:J5')[0]);
        $this->assertNotContains('Avg cost', $sheet->rangeToArray('A5:J5')[0]);
        $this->assertSame(1, $sheet->getHighestRow() - 5);
    }

    public function test_pdf_export_and_admin_only_report_refused_for_operator(): void
    {
        $file = ReportExporter::export(ReportRegistry::find('outward'), $this->admin, 'pdf');
        $this->assertStringStartsWith('%PDF', $file['content']);

        $this->expectException(AuthorizationException::class);
        ReportExporter::export(ReportRegistry::find('item-consumption'), $this->operator, 'pdf');
    }

    public function test_viewer_export_action_downloads(): void
    {
        Livewire::test(ReportViewer::class, ['report' => 'outward'])
            ->callAction('xlsxAll')
            ->assertFileDownloaded();
    }
}
