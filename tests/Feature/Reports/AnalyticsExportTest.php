<?php

namespace Tests\Feature\Reports;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Department;
use App\Models\Item;
use App\Models\OpeningStock;
use App\Models\OutwardVoucher;
use App\Models\Uom;
use App\Models\User;
use App\Reports\Analytics\AnalyticsReport;
use App\Services\AnalyticsExporter;
use App\Services\OpeningStockService;
use App\Services\OutwardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** The Excel/PDF files are drawn from the same report definition as the screen and must agree with the ledger. */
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

    private function load(string $content): Spreadsheet
    {
        $path = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($path, $content);
        try {
            return IOFactory::load($path);
        } finally {
            @unlink($path);
        }
    }

    public function test_excel_contains_native_charts_data_sheets_and_the_filter_summary(): void
    {
        $file = AnalyticsExporter::exportReport(AnalyticsReport::find('consumption'), $this->admin, 'xlsx', ['fy' => 'all']);

        $this->assertStringEndsWith('.xlsx', $file['filename']);
        $path = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($path, $file['content']);
        $zip = new \ZipArchive;
        $zip->open($path);
        $parts = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $parts[] = $zip->getNameIndex($i);
        }
        $zip->close();
        @unlink($path);
        $this->assertNotEmpty(preg_grep('#^xl/charts/chart\d+\.xml$#', $parts), 'native charts missing');

        $book = $this->load($file['content']);
        $this->assertSame('Summary', $book->getSheet(0)->getTitle());
        $this->assertStringContainsString('All time', json_encode($book->getSheet(0)->toArray()));
        $this->assertGreaterThan(1, $book->getSheetCount());
        $this->assertStringContainsString('1,000.00', json_encode($book->getSheet(1)->toArray()), 'consumption value missing');
    }

    public function test_the_file_name_and_summary_say_what_it_was_prepared_for(): void
    {
        $item = Item::first();
        $file = AnalyticsExporter::exportReport(AnalyticsReport::find('consumption'), $this->admin, 'xlsx', ['fy' => 2026, 'item' => $item->id]);

        $this->assertStringContainsString(strtolower($item->code), $file['filename']);
        $this->assertStringContainsString('fy-2026-27', $file['filename']);

        $summary = $this->load($file['content'])->getSheetByName('Summary');
        $text = json_encode($summary->toArray());
        $this->assertStringContainsString('Consumption Analysis', $text);
        $this->assertStringContainsString($item->name, $text);
        $this->assertStringContainsString($this->admin->name, $text);
    }

    public function test_pdf_is_valid_and_every_export_is_audited(): void
    {
        $png = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';
        $file = AnalyticsExporter::exportReport(AnalyticsReport::find('consumption'), $this->admin, 'pdf', ['fy' => 'all'], 'filtered', ['x' => $png, 'bad' => 'javascript:alert(1)']);

        $this->assertStringStartsWith('%PDF', $file['content']);
        $log = AuditLog::where('action', 'analytics.exported')->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertSame('pdf', $log->after['format'] ?? null);
    }

    public function test_an_unknown_format_is_refused(): void
    {
        $this->expectException(HttpException::class);
        AnalyticsExporter::exportReport(AnalyticsReport::find('consumption'), $this->admin, 'csv', []);
    }

    public function test_exported_chart_data_agrees_with_the_ledger(): void
    {
        $data = AnalyticsReport::find('consumption')->build($this->admin, ['fy' => 'all']);
        $this->assertNotEmpty($data['charts']);

        // Ledger: issued 10 Nos at WAC 100 = 1000, and every Admin value chart that sums consumption agrees.
        $ledger = (string) DB::table('stock_movements')->where('movement_type', 'outward')->sum('value_change');
        $this->assertSame('1000.00', bcmul(ltrim($ledger, '-'), '1', 2));
        // One department only here, so its one-bar breakdown is (rightly) not drawn; the monthly series carries the same total.
        $monthly = collect($data['charts'])->firstWhere('key', 'monthly');
        $this->assertNotNull($monthly);
        $this->assertEquals(1000.0, array_sum($monthly['datasets'][0]['data']));
    }

    public function test_an_operator_build_carries_no_money(): void
    {
        $data = AnalyticsReport::find('consumption')->build($this->operator, ['fy' => 'all']);

        $this->assertNotEmpty($data['charts']);
        $blob = json_encode($data);
        $this->assertStringNotContainsString('₹', $blob);
        $this->assertStringNotContainsString('1000', $blob);
    }

    public function test_a_filter_with_no_matches_leaves_nothing_to_draw(): void
    {
        $data = AnalyticsReport::find('consumption')->build($this->admin, ['fy' => 'all', 'department' => 999999]);

        $this->assertSame([], $data['charts']);
    }
}
