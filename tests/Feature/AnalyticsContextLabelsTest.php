<?php

namespace Tests\Feature;

use App\Filament\Pages\ConsumptionAnalysis;
use App\Filament\Widgets\Analytics\DepartmentQuantityChart;
use App\Models\Category;
use App\Models\Item;
use App\Models\Uom;
use App\Models\User;
use App\Reports\ReportRegistry;
use App\Services\Analytics\AnalyticsContext;
use App\Services\AnalyticsExporter;
use App\Services\ReportExporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class AnalyticsContextLabelsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Item $item;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create(['name' => 'Asha Admin']);
        $this->actingAs($this->admin);
        $this->item = Item::create(['name' => 'Ball Bearing 6205', 'category_id' => Category::create(['name' => 'Mechanical'])->id, 'uom_id' => Uom::create(['name' => 'Nos'])->id, 'min_stock' => 5]);
    }

    public function test_context_line_names_the_item_with_its_code_and_the_period(): void
    {
        $line = AnalyticsContext::line(['fy' => 2026, 'item' => $this->item->id]);

        $this->assertStringContainsString('Period: FY 2026-27', $line);
        $this->assertStringContainsString("Item: {$this->item->code} – Ball Bearing 6205", $line);
        $this->assertStringContainsString('all departments', AnalyticsContext::line(['fy' => 2026]), 'unfiltered says so explicitly');
    }

    public function test_chart_subtitle_and_page_subheading_state_what_is_shown(): void
    {
        $chart = app(DepartmentQuantityChart::class);
        $chart->pageFilters = ['fy' => 2026, 'item' => $this->item->id];
        $this->assertStringContainsString("Item: {$this->item->code} – Ball Bearing 6205", strip_tags((string) $chart->getDescription()));

        $page = app(ConsumptionAnalysis::class);
        $page->filters = ['fy' => 2026, 'item' => $this->item->id];
        $this->assertStringContainsString('Ball Bearing 6205', (string) $page->getSubheading());
        $this->assertSame(1, $page->getColumns(), 'one chart per row');
    }

    public function test_download_says_what_it_was_prepared_for_and_filename_carries_the_filters(): void
    {
        $filters = ['fy' => 2026, 'item' => $this->item->id];
        $file = AnalyticsExporter::export(ConsumptionAnalysis::class, $this->admin, 'xlsx', $filters, 'filtered');

        $this->assertStringContainsString(strtolower($this->item->code), $file['filename']);
        $this->assertStringContainsString('fy-2026-27', $file['filename']);

        $path = tempnam(sys_get_temp_dir(), 'x').'.xlsx';
        file_put_contents($path, $file['content']);
        $sheet = IOFactory::load($path)->getSheetByName('Summary');
        @unlink($path);
        $this->assertStringContainsString('Prepared for: Outward & Consumption Analysis', (string) $sheet->getCell('A3')->getValue());
        $this->assertStringContainsString("Item: {$this->item->code} – Ball Bearing 6205", (string) $sheet->getCell('A3')->getValue());
        $this->assertStringContainsString('Asha Admin', (string) $sheet->getCell('A2')->getValue());
    }

    public function test_detailed_reports_describe_filters_in_names_not_ids(): void
    {
        $text = ReportExporter::describeFilters(['item_id' => $this->item->id, 'from' => '2026-04-01', 'to' => '2026-12-06'], null);

        $this->assertStringContainsString('Item: '.$this->item->code.' – Ball Bearing 6205', $text);
        $this->assertStringContainsString('Period: 2026-04-01 to 2026-12-06', $text);
        $this->assertStringNotContainsString('item_id', $text);
        $this->assertSame('No filters — all records', ReportExporter::describeFilters([], null));

        $file = ReportExporter::export(ReportRegistry::find('outward'), $this->admin, 'xlsx', ['item_id' => $this->item->id]);
        $this->assertStringContainsString(strtolower($this->item->code), $file['filename']);
    }
}
