<?php

namespace Tests\Feature;

use App\Filament\Pages\ConsumptionAnalysis;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Department;
use App\Models\Item;
use App\Models\OpeningStock;
use App\Models\OutwardVoucher;
use App\Models\Uom;
use App\Models\User;
use App\Reports\ReportRegistry;
use App\Services\Analytics\AnalyticsFilters;
use App\Services\Analytics\ConsumptionAnalytics;
use App\Services\AnalyticsExporter;
use App\Services\OpeningStockService;
use App\Services\OutwardService;
use App\Services\ReportExporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class AnalyticsExportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $operator;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->admin = User::factory()->admin()->create();
        $this->operator = User::factory()->create();
        $this->actingAs($this->admin);

        $item = Item::create(['name' => 'Bearing', 'category_id' => Category::create(['name' => 'Mechanical'])->id, 'uom_id' => Uom::create(['name' => 'Nos'])->id, 'min_stock' => 0]);
        $dept = Department::create(['name' => 'Extrusion']);
        $os = OpeningStock::create(['transaction_date' => now()->subDays(60)->toDateString()]);
        $os->lines()->create(['item_id' => $item->id, 'quantity' => 100, 'total_value' => 10000]);
        OpeningStockService::post($os, $this->admin);

        $v = OutwardVoucher::create(['department_id' => $dept->id, 'transaction_date' => now()->subDays(3)->toDateString(), 'requested_by' => 'X']);
        $v->lines()->create(['item_id' => $item->id, 'quantity' => 10]);
        Storage::disk('local')->put('outward-attachments/a.pdf', "%PDF-1.4\n%%EOF");
        OutwardService::attachStored($v, 'outward-attachments/a.pdf', 'a.pdf', $this->admin);
        OutwardService::post($v, $this->admin);
    }

    private function sheetNames(string $xlsx): array
    {
        $path = tempnam(sys_get_temp_dir(), 'x').'.xlsx';
        file_put_contents($path, $xlsx);
        $zip = new \ZipArchive;
        $zip->open($path);
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = $zip->getNameIndex($i);
        }
        $zip->close();
        @unlink($path);

        return $names;
    }

    public function test_excel_contains_native_charts_data_sheets_and_filter_summary(): void
    {
        $file = AnalyticsExporter::export(ConsumptionAnalysis::class, $this->admin, 'xlsx', ['fy' => 'all']);

        $this->assertStringEndsWith('.xlsx', $file['filename']);
        $parts = $this->sheetNames($file['content']);
        $this->assertNotEmpty(preg_grep('#^xl/charts/chart\d+\.xml$#', $parts), 'native charts missing');

        $path = tempnam(sys_get_temp_dir(), 'x').'.xlsx';
        file_put_contents($path, $file['content']);
        $book = IOFactory::load($path);
        @unlink($path);
        $this->assertSame('Summary', $book->getSheet(0)->getTitle());
        $this->assertStringContainsString('Period: all time', (string) $book->getSheet(0)->getCell('A3')->getValue());
        $this->assertGreaterThan(1, $book->getSheetCount());
        $this->assertStringContainsString('1,000.00', json_encode($book->getSheet(1)->toArray()), 'consumption value missing');
    }

    public function test_operator_export_has_no_monetary_data(): void
    {
        $this->actingAs($this->operator);
        $data = AnalyticsExporter::collect(ConsumptionAnalysis::class, ['fy' => 'all']);

        $this->assertNotEmpty($data['charts']);
        $blob = json_encode($data);
        $this->assertStringNotContainsString('₹', $blob);
        $this->assertStringNotContainsString('1000', $blob);
        foreach ($data['charts'] as $c) {
            $this->assertStringNotContainsString('value', strtolower($c['title']));
        }
    }

    public function test_pdf_is_valid_and_export_is_audited(): void
    {
        $png = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';
        $file = AnalyticsExporter::export(ConsumptionAnalysis::class, $this->admin, 'pdf', ['fy' => 'all'], 'filtered', ['Department-wise Material Consumption Value Analysis' => $png, 'bad' => 'javascript:alert(1)']);

        $this->assertStringStartsWith('%PDF', $file['content']);
        $log = AuditLog::where('action', 'analytics.exported')->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertSame('pdf', $log->after['format'] ?? null);
    }

    public function test_export_chart_data_agrees_with_analytics_service_and_ledger(): void
    {
        $data = AnalyticsExporter::collect(ConsumptionAnalysis::class, ['fy' => 'all']);
        $chart = collect($data['charts'])->firstWhere('title', 'Department-wise Material Consumption Value Analysis');

        $this->assertNotNull($chart);
        $rows = (new ConsumptionAnalytics($this->admin))->grouped('department', AnalyticsFilters::fromArray(['fy' => 'all']));
        $this->assertSame($rows->pluck('label')->all(), $chart['labels']);
        $this->assertEquals($rows->pluck('net_value')->map(fn ($v) => (float) $v)->all(), $chart['datasets'][0]['data']);

        // Ledger: issued 10 Nos at WAC 100 = 1000.
        $ledger = (string) DB::table('stock_movements')->where('movement_type', 'outward')->sum('value_change');
        $this->assertSame('1000.00', bcmul(ltrim($ledger, '-'), '1', 2));
        $this->assertEquals(1000.0, array_sum($chart['datasets'][0]['data']));
    }

    public function test_filters_change_both_chart_and_export_the_same_way(): void
    {
        $none = AnalyticsExporter::collect(ConsumptionAnalysis::class, ['fy' => 'all', 'department' => 999999]);
        $this->assertSame([], $none['charts']); // nothing honest to draw, so nothing is exported
        $this->assertStringContainsString('Period: all time', AnalyticsExporter::describe(['fy' => 'all']));
    }

    public function test_every_registered_report_exports_to_excel_and_pdf_for_both_roles(): void
    {
        foreach ([$this->admin, $this->operator] as $user) {
            $this->actingAs($user);
            foreach (ReportRegistry::availableTo($user) as $report) {
                foreach (['xlsx', 'pdf'] as $format) {
                    $file = ReportExporter::export($report, $user, $format);
                    $this->assertNotEmpty($file['content'], "{$report->key()} {$format}");
                }
            }
        }
    }

    public function test_page_export_actions_are_available_and_run(): void
    {
        Livewire::test(ConsumptionAnalysis::class)
            ->callAction('xlsxFiltered')->assertFileDownloaded()
            ->callAction('pdfAll')->assertFileDownloaded();
    }
}
