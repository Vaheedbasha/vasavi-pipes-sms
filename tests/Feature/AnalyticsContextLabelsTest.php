<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Item;
use App\Models\Uom;
use App\Models\User;
use App\Reports\ReportRegistry;
use App\Services\Analytics\AnalyticsContext;
use App\Services\ReportExporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
