<?php

namespace Tests\Feature\Reports;

use App\Livewire\Home;
use App\Livewire\Reports\ConsumptionAnalysis;
use App\Livewire\Reports\FinancialYearComparison;
use App\Models\Category;
use App\Models\Department;
use App\Models\InwardTransaction;
use App\Models\Item;
use App\Models\Machine;
use App\Models\OpeningStock;
use App\Models\OutwardVoucher;
use App\Models\Supplier;
use App\Models\Uom;
use App\Models\User;
use App\Reports\Analytics\AnalyticsReport;
use App\Services\Analytics\AnalyticsContext;
use App\Services\Analytics\AnalyticsFilters;
use App\Services\InwardService;
use App\Services\OpeningStockService;
use App\Services\OutwardService;
use App\Support\FinancialYear;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Charts follow the filters, say what they are about, and show every row the data has (no "Top 10", no "All others").
 * Fifteen items, departments and suppliers are used on purpose: more than any old cut-off.
 */
class ChartFiltersTest extends TestCase
{
    use RefreshDatabase;

    private const COUNT = 15;

    private User $admin;

    private User $operator;

    /** @var list<Item> */
    private array $items = [];

    /** @var list<Department> */
    private array $departments = [];

    private Machine $machine;

    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->admin = User::factory()->admin()->create();
        $this->operator = User::factory()->create();
        $this->actingAs($this->admin);

        $nos = Uom::create(['name' => 'Nos']);
        $mech = Category::create(['name' => 'Mechanical']);
        $this->machine = Machine::create(['name' => 'Extruder 1']);
        $os = OpeningStock::create(['transaction_date' => now()->subDays(80)->toDateString()]);

        for ($i = 1; $i <= self::COUNT; $i++) {
            $item = Item::create(['name' => "Part {$i}", 'category_id' => ($i % 2 ? $mech : Category::firstOrCreate(['name' => 'Rubber']))->id, 'uom_id' => $nos->id, 'min_stock' => 0]);
            $this->items[] = $item;
            $dept = Department::create(['name' => "Dept {$i}"]);
            $this->departments[] = $dept;
            $os->lines()->create(['item_id' => $item->id, 'quantity' => 100, 'total_value' => 1000]);
        }
        OpeningStockService::post($os, $this->admin);
        $this->machine->syncDepartments([$this->departments[0]->id]);

        for ($i = 0; $i < self::COUNT; $i++) {
            $supplier = Supplier::create(['name' => 'Supplier '.($i + 1), 'contact_person' => 'R', 'phone' => '9876543210', 'address' => 'Hyd']);
            $this->supplier ??= $supplier;
            $in = InwardTransaction::create(['supplier_id' => $supplier->id, 'invoice_number' => 'S'.$i, 'invoice_date' => now()->subDays(20 + $i)->toDateString(), 'transaction_date' => now()->subDays(20 + $i)->toDateString()]);
            $in->lines()->create(['item_id' => $this->items[$i]->id, 'quantity' => 10 + $i, 'line_total' => 100 + $i * 10]);
            InwardService::post($in, $this->admin);

            $v = OutwardVoucher::create(['department_id' => $this->departments[$i]->id, 'transaction_date' => now()->subDays(10 + $i)->toDateString(), 'requested_by' => 'X']);
            $v->lines()->create(['item_id' => $this->items[$i]->id, 'quantity' => 5 + $i, 'machine_id' => $i === 0 ? $this->machine->id : null]);
            $path = 'outward-attachments/'.uniqid().'.pdf';
            Storage::disk('local')->put($path, "%PDF-1.4\n%%EOF");
            OutwardService::attachStored($v, $path, 'a.pdf', $this->admin);
            OutwardService::post($v, $this->admin);
        }
    }

    /** @return array<string, array<string, mixed>> chart key => chart */
    private function charts(string $page, User $user, array $filters = []): array
    {
        $built = AnalyticsReport::find($page)->build($user, ['fy' => 'all'] + $filters);

        return collect($built['charts'])->keyBy('key')->all();
    }

    public function test_no_chart_is_cut_to_a_top_n_and_nothing_is_folded_into_all_others(): void
    {
        foreach (['stock', 'inward', 'consumption', 'financial-year'] as $page) {
            foreach ([$this->admin, $this->operator] as $user) {
                foreach ($this->charts($page, $user, $page === 'financial-year' ? ['compare' => [(string) FinancialYear::current()]] : []) as $chart) {
                    $this->assertStringNotContainsString('Top 10', $chart['title'].$chart['description'], "{$page}/{$chart['key']}");
                    $this->assertNotContains('All others', $chart['labels'], "{$page}/{$chart['key']}");
                }
            }
        }

        $items = $this->charts('consumption', $this->admin)['items'];
        $this->assertCount(self::COUNT, $items['labels'], 'consumption shows every item that was issued');
        $this->assertCount(self::COUNT, $this->charts('consumption', $this->admin)['department-value']['labels']);
        $this->assertCount(self::COUNT, $this->charts('inward', $this->admin)['suppliers']['labels']);
        $this->assertCount(self::COUNT, $this->charts('inward', $this->admin)['items']['labels']);
        $this->assertCount(self::COUNT, $this->charts('stock', $this->admin)['top-items']['labels']);
    }

    public function test_a_long_list_of_bars_runs_horizontally_and_a_pie_keeps_every_slice(): void
    {
        $this->assertTrue($this->charts('consumption', $this->admin)['department-value']['horizontal']);
        $this->assertCount(self::COUNT, $this->charts('financial-year', $this->admin, ['compare' => [(string) FinancialYear::current()]])['department-share']['labels']);
    }

    public function test_charts_follow_the_filters_and_name_their_subject(): void
    {
        $dept = $this->departments[0];
        $charts = $this->charts('consumption', $this->admin, ['department' => $dept->id]);

        $this->assertArrayNotHasKey('department-value', $charts, 'a pinned department is not broken down by department again');
        foreach ($charts as $chart) {
            $this->assertStringContainsString($dept->name, $chart['title'], 'the title names the department');
            $this->assertStringContainsString('Department: '.$dept->name, $chart['scope']);
            $this->assertStringContainsString('Period:', $chart['scope']);
        }

        // One item pinned: no category / item breakdowns and no status donut; its own history stays.
        $item = $this->items[3];
        $stock = $this->charts('stock', $this->admin, ['item' => $item->id]);
        $this->assertArrayNotHasKey('status', $stock);
        $this->assertArrayNotHasKey('category', $stock);
        $this->assertArrayNotHasKey('top-items', $stock);
        $this->assertArrayHasKey('item-level', $stock);
        $this->assertStringContainsString($item->name, $stock['item-level']['title']);

        $inward = $this->charts('inward', $this->admin, ['item' => $item->id]);
        $this->assertArrayNotHasKey('items', $inward);
        $this->assertArrayNotHasKey('categories', $inward);
        $this->assertStringContainsString($item->name, $inward['rate']['title']);
    }

    public function test_every_filter_narrows_each_report_and_the_totals_match_the_data(): void
    {
        $i = 4;
        $item = $this->items[$i];
        $dept = $this->departments[$i];

        // Consumption: the item filter's series adds up to exactly that item's posted outward value (WAC 10 per unit).
        $monthly = $this->charts('consumption', $this->admin, ['item' => $item->id])['monthly'];
        $this->assertEqualsWithDelta((5 + $i) * 10, array_sum($monthly['datasets'][0]['data']), 0.01);
        $byDept = $this->charts('consumption', $this->admin, ['item' => $item->id])['department-value'] ?? null;
        $this->assertNull($byDept, 'one department only: a one-bar chart is dropped');

        $monthly = $this->charts('consumption', $this->admin, ['department' => $dept->id])['monthly'];
        $this->assertEqualsWithDelta((5 + $i) * 10, array_sum($monthly['datasets'][0]['data']), 0.01);

        // Machine filter: only the first voucher used the machine.
        $m = $this->charts('consumption', $this->admin, ['machine' => $this->machine->id])['monthly'];
        $this->assertEqualsWithDelta(5 * 10, array_sum($m['datasets'][0]['data']), 0.01);
        $none = $this->charts('consumption', $this->admin, ['machine' => 'none'])['monthly'];
        $this->assertEqualsWithDelta(array_sum(range(6, 5 + self::COUNT - 1)) * 10, array_sum($none['datasets'][0]['data']), 0.01);

        // Inward: supplier and item filters.
        $in = $this->charts('inward', $this->admin, ['supplier' => $this->supplier->id])['monthly'];
        $this->assertEqualsWithDelta(100, array_sum($in['datasets'][0]['data']), 0.01);
        $in = $this->charts('inward', $this->admin, ['item' => $item->id])['monthly'];
        $this->assertEqualsWithDelta(100 + $i * 10, array_sum($in['datasets'][0]['data']), 0.01);

        // Category filter: only that category's items are on the bars.
        $mech = Category::where('name', 'Mechanical')->first();
        $labels = $this->charts('consumption', $this->admin, ['category' => $mech->id])['items']['labels'];
        $this->assertCount((int) ceil(self::COUNT / 2), $labels);
        $this->assertCount(self::COUNT - (int) ceil(self::COUNT / 2), $this->charts('stock', $this->admin, ['category' => Category::where('name', 'Rubber')->first()->id])['top-items']['labels']);

        // Dates: a window before every voucher leaves nothing to draw.
        $this->assertSame([], AnalyticsReport::find('consumption')->build($this->admin, ['from' => '2001-01-01', 'to' => '2001-01-31'])['charts']);
    }

    public function test_operators_get_the_same_filtered_charts_without_money(): void
    {
        foreach (['stock', 'inward', 'consumption'] as $page) {
            $built = AnalyticsReport::find($page)->build($this->operator, ['fy' => 'all', 'category' => Category::where('name', 'Mechanical')->first()->id]);
            $this->assertNotEmpty($built['charts'], $page);
            $json = json_encode($built);
            $this->assertStringNotContainsString('currency', $json);
            $this->assertStringNotContainsString('₹', $json);
        }
    }

    public function test_comparing_years_keeps_the_four_newest_ticks_and_the_labels_say_so(): void
    {
        $this->actingAs($this->admin);
        $current = FinancialYear::current();
        $years = array_map('strval', range($current - 5, $current));

        $c = Livewire::test(FinancialYearComparison::class)->set('filters.compare', $years);
        $this->assertSame(array_slice($years, -4), array_values($c->get('filters.compare')));
        $c->assertViewHas('kpis', fn ($k) => count($k) === 4)->assertDontSee('Period: FY');

        $f = AnalyticsFilters::fromArray(['compare' => [$current, $current - 2]]);
        $this->assertSame([$current, $current - 2], $f->compare);
        $this->assertStringContainsString('Compared: '.FinancialYear::label($current - 2).', '.FinancialYear::label($current), AnalyticsContext::line(['compare' => [(string) $current, (string) ($current - 2)]]));
    }

    public function test_the_report_page_shows_the_scope_of_each_chart(): void
    {
        $this->actingAs($this->admin);
        $dept = $this->departments[0];

        Livewire::test(ConsumptionAnalysis::class)->set('filters.fy', 'all')->set('filters.department', (string) $dept->id)
            ->assertSee('Department: '.$dept->name)->assertSee('All ')->assertDontSee('Top 10');
    }

    public function test_the_dashboard_links_every_figure_and_lists_every_department(): void
    {
        $this->actingAs($this->admin);

        $component = Livewire::test(Home::class)->set('period', 'fy');
        $component->assertViewHas('deptLabels', fn ($l) => count($l) === self::COUNT);
        $component->assertViewHas('deptLinks', fn ($links) => count($links) === self::COUNT && str_contains($links[0], '/app/reports/consumption') && str_contains($links[0], 'department'));
        $component->assertSee(route('sms.reports.stock'), false)->assertSee('Download PDF');
    }

    public function test_the_dashboard_pdf_downloads_and_an_operator_file_has_no_money(): void
    {
        foreach ([$this->admin, $this->operator] as $user) {
            $this->actingAs($user);
            Livewire::test(Home::class)->call('exportPdf', [])->assertFileDownloaded();
        }
        $this->assertDatabaseHas('audit_logs', ['action' => 'analytics.exported']);

        $this->actingAs($this->operator);
        $c = Livewire::test(Home::class);
        $this->assertStringNotContainsString('₹', json_encode($c->viewData('flow')));
        $c->assertDontSee('₹');
    }
}
