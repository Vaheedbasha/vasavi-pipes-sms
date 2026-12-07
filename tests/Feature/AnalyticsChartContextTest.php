<?php

namespace Tests\Feature;

use App\Filament\Pages\ConsumptionAnalysis;
use App\Filament\Pages\InwardAnalysis;
use App\Filament\Pages\StockAnalysis;
use App\Filament\Widgets\Analytics\DepartmentQuantityChart;
use App\Filament\Widgets\Analytics\DepartmentValueChart;
use App\Filament\Widgets\Analytics\ItemRankingChart;
use App\Filament\Widgets\Analytics\StockReorderChart;
use App\Models\Category;
use App\Models\Department;
use App\Models\InwardTransaction;
use App\Models\Item;
use App\Models\ItemBalance;
use App\Models\OpeningStock;
use App\Models\OutwardVoucher;
use App\Models\Supplier;
use App\Models\Uom;
use App\Models\User;
use App\Services\Analytics\AnalyticsFilters;
use App\Services\Analytics\StockAnalytics;
use App\Services\AnalyticsExporter;
use App\Services\InwardService;
use App\Services\OpeningStockService;
use App\Services\OutwardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AnalyticsChartContextTest extends TestCase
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

    private function inward(Item $item, string $qty, string $total): void
    {
        $t = InwardTransaction::create(['supplier_id' => $this->sup->id, 'invoice_number' => 'I'.uniqid(), 'invoice_date' => now()->toDateString(), 'transaction_date' => now()->subDays(10)->toDateString()]);
        $t->lines()->create(['item_id' => $item->id, 'quantity' => $qty, 'line_total' => $total]);
        InwardService::post($t, $this->admin);
    }

    private function outward(Item $item, string $qty): void
    {
        $v = OutwardVoucher::create(['department_id' => $this->ext->id, 'transaction_date' => now()->subDays(3)->toDateString(), 'requested_by' => 'X']);
        $v->lines()->create(['item_id' => $item->id, 'quantity' => $qty]);
        $path = 'outward-attachments/'.uniqid().'.pdf';
        Storage::disk('local')->put($path, "%PDF-1.4\n%%EOF");
        OutwardService::attachStored($v, $path, 'a.pdf', $this->admin);
        OutwardService::post($v, $this->admin);
    }

    private function titles(string $page, array $filters): array
    {
        return array_column(AnalyticsExporter::collect($page, ['fy' => 'all'] + $filters)['charts'], 'title');
    }

    public function test_bridge_reconciles_to_balances_and_explains_outward_exceeding_inward(): void
    {
        $this->inward($this->bearing, '10', '2000');
        $this->outward($this->oil, '80'); // far more than the period's inward: it draws on opening stock

        $b = (new StockAnalytics($this->admin))->bridge(AnalyticsFilters::fromArray(['fy' => 'all']));

        $this->assertSame('15000.00', $b['opening_loaded'], 'both opening lines are loaded');
        $this->assertSame('2000.00', $b['inward']);
        $this->assertSame('-4000.00', $b['outward']); // 80 Ltr at 50/Ltr
        $this->assertTrue(bccomp(ltrim($b['outward'], '-'), $b['inward'], 2) > 0, 'outward value exceeds inward value');
        $this->assertSame(bcadd((string) ItemBalance::sum('stock_value'), '0', 2), $b['closing']);
        $this->assertSame([], (new StockAnalytics($this->operator))->bridge(AnalyticsFilters::fromArray(['fy' => 'all'])), 'no money for operators');
    }

    public function test_charts_are_hidden_when_a_filter_already_pins_their_dimension(): void
    {
        $this->outward($this->oil, '5');
        $dept = AnalyticsFilters::fromArray(['department' => $this->ext->id]);
        $item = AnalyticsFilters::fromArray(['item' => $this->oil->id]);
        $none = AnalyticsFilters::fromArray([]);

        $this->assertTrue(DepartmentValueChart::relevantFor($none));
        $this->assertFalse(DepartmentValueChart::relevantFor($dept));
        $this->assertFalse(DepartmentQuantityChart::relevantFor($dept));
        $this->assertTrue(ItemRankingChart::relevantFor($dept));
        $this->assertFalse(ItemRankingChart::relevantFor($item));

        $this->assertContains('Department-wise Material Consumption Value Analysis', $this->titles(ConsumptionAnalysis::class, []));
        $this->assertNotContains('Department-wise Material Consumption Value Analysis', $this->titles(ConsumptionAnalysis::class, ['department' => $this->ext->id]));
        $this->assertNotContains('Highest-consuming Items', $this->titles(ConsumptionAnalysis::class, ['item' => $this->oil->id]));
    }

    public function test_item_specific_charts_appear_only_with_an_item_filter(): void
    {
        $this->inward($this->oil, '10', '1000');

        $without = array_merge($this->titles(StockAnalysis::class, []), $this->titles(InwardAnalysis::class, []));
        foreach (['Stock Level Over Time', 'Average Cost per Unit Over Time', 'Purchase Rate Over Time'] as $t) {
            $this->assertNotContains($t, $without);
        }

        $stock = $this->titles(StockAnalysis::class, ['item' => $this->oil->id]);
        $this->assertContains('Stock Level Over Time', $stock);
        $this->assertContains('Average Cost per Unit Over Time', $stock);
        $this->assertContains('Purchase Rate Over Time', $this->titles(InwardAnalysis::class, ['item' => $this->oil->id]));
    }

    public function test_item_trend_gives_month_end_quantity_cost_and_purchase_rate_and_hides_money_from_operators(): void
    {
        $this->inward($this->oil, '100', '10000'); // paid 100/Ltr on top of 50/Ltr opening

        $f = AnalyticsFilters::fromArray(['fy' => 'all', 'item' => $this->oil->id]);
        $rows = (new StockAnalytics($this->admin))->itemTrend($f);
        $last = end($rows);
        $this->assertSame('200.00', $last['qty']);
        $this->assertSame('75.0000', $last['cost']); // (5000 + 10000) / 200
        $rates = array_filter(array_column($rows, 'rate'));
        $this->assertSame(['100.0000'], array_values($rates));

        $opRows = (new StockAnalytics($this->operator))->itemTrend($f);
        $this->assertSame('200.00', end($opRows)['qty']);
        $this->assertNull(end($opRows)['cost']);
        $this->assertNull(end($opRows)['rate']);
        $this->assertSame([], (new StockAnalytics($this->admin))->itemTrend(AnalyticsFilters::fromArray(['fy' => 'all'])));
    }

    public function test_reorder_chart_labels_out_of_stock_items_instead_of_a_blank_bar(): void
    {
        $this->outward($this->bearing, '100'); // bearing has a minimum of 50 and is now at zero

        $chart = app(StockReorderChart::class);
        $chart->pageFilters = ['fy' => 'all'];
        $m = new \ReflectionMethod($chart, 'getData');
        $data = $m->invoke($chart);

        $this->assertSame(0, (int) $data['datasets'][0]['data'][0]);
        $this->assertSame('Out of stock', $data['datasets'][0]['valueText'][0]);
    }

    public function test_long_labels_wrap_instead_of_being_cut_off(): void
    {
        $chart = app(ItemRankingChart::class);
        $chart->pageFilters = ['fy' => 'all'];
        $m = new \ReflectionMethod($chart, 'getOptions');
        $js = (string) $m->invoke($chart);

        $this->assertStringContainsString('out.length > 3', $js);
        $this->assertStringNotContainsString('l.slice(0, 31)', $js);
    }

    public function test_overview_shows_the_bridge_to_admins_only_and_no_money_to_operators(): void
    {
        $this->inward($this->oil, '10', '1000');

        $this->get('/admin/analytics/overview')->assertOk()->assertSee('Stock Value Bridge')->assertSee('Closing stock value');

        $this->actingAs($this->operator);
        $this->get('/admin/analytics/overview')->assertOk()->assertDontSee('Stock Value Bridge')->assertDontSee('Closing stock value')->assertSee('Low stock');
    }
}
