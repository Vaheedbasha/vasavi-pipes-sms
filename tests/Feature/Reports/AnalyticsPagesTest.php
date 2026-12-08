<?php

namespace Tests\Feature\Reports;

use App\Livewire\Reports\ConsumptionAnalysis;
use App\Livewire\Reports\FinancialYearComparison;
use App\Livewire\Reports\InwardAnalysis;
use App\Livewire\Reports\StockAnalysis;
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
use App\Services\Analytics\AnalyticsFilters;
use App\Services\AnalyticsExporter;
use App\Services\InwardService;
use App\Services\OpeningStockService;
use App\Services\OutwardService;
use App\Support\FinancialYear;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class AnalyticsPagesTest extends TestCase
{
    use RefreshDatabase;

    private const PAGES = [
        'stock' => StockAnalysis::class,
        'inward' => InwardAnalysis::class,
        'consumption' => ConsumptionAnalysis::class,
        'financial-year' => FinancialYearComparison::class,
    ];

    private User $admin;

    private User $operator;

    private Item $bearing;

    private Department $extrusion;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->admin = User::factory()->admin()->create();
        $this->operator = User::factory()->create();
        $this->actingAs($this->admin);

        $nos = Uom::create(['name' => 'Nos']);
        $mech = Category::create(['name' => 'Mechanical']);
        $this->bearing = Item::create(['name' => 'Bearing', 'category_id' => $mech->id, 'uom_id' => $nos->id, 'min_stock' => 500]);
        $seal = Item::create(['name' => 'Seal', 'category_id' => Category::create(['name' => 'Rubber'])->id, 'uom_id' => $nos->id, 'min_stock' => 0]);
        $supplier = Supplier::create(['name' => 'Sri Traders', 'contact_person' => 'R', 'phone' => '9876543210', 'address' => 'Hyd']);
        $this->extrusion = Department::create(['name' => 'Extrusion']);
        $moulding = Department::create(['name' => 'Moulding']);
        $machine = Machine::create(['name' => 'Extruder 1']);
        $machine->syncDepartments([$this->extrusion->id]);

        $os = OpeningStock::create(['transaction_date' => now()->subDays(80)->toDateString()]);
        $os->lines()->create(['item_id' => $this->bearing->id, 'quantity' => 100, 'total_value' => 10000]);
        $os->lines()->create(['item_id' => $seal->id, 'quantity' => 50, 'total_value' => 2500]);
        OpeningStockService::post($os, $this->admin);

        foreach ([[$this->bearing, 40, 4400, 50], [$seal, 20, 1100, 20]] as [$item, $qty, $total, $daysAgo]) {
            $in = InwardTransaction::create(['supplier_id' => $supplier->id, 'invoice_number' => 'S'.random_int(1000, 99999), 'invoice_date' => now()->subDays($daysAgo)->toDateString(), 'transaction_date' => now()->subDays($daysAgo)->toDateString()]);
            $in->lines()->create(['item_id' => $item->id, 'quantity' => $qty, 'line_total' => $total]);
            InwardService::post($in, $this->admin);
        }

        $this->outward($this->extrusion, $this->bearing, 30, $machine, 40);
        $this->outward($moulding, $seal, 10, null, 15);
    }

    private function outward(Department $dept, Item $item, int $qty, ?Machine $machine, int $daysAgo): void
    {
        $v = OutwardVoucher::create(['department_id' => $dept->id, 'transaction_date' => now()->subDays($daysAgo)->toDateString(), 'requested_by' => 'X']);
        $v->lines()->create(['item_id' => $item->id, 'quantity' => $qty, 'machine_id' => $machine?->id]);
        $path = 'outward-attachments/'.uniqid().'.pdf';
        Storage::disk('local')->put($path, "%PDF-1.4\n%%EOF");
        OutwardService::attachStored($v, $path, 'a.pdf', $this->admin);
        OutwardService::post($v, $this->admin);
    }

    public function test_every_page_opens_for_both_roles_and_draws_charts(): void
    {
        foreach (self::PAGES as $key => $component) {
            $this->actingAs($this->admin)->get(route("sms.reports.{$key}"))->assertOk()->assertSee('<canvas', false)->assertSee('₹');
            $this->actingAs($this->operator)->get(route("sms.reports.{$key}"))->assertOk()->assertSee('<canvas', false);
        }
    }

    public function test_a_stores_operator_never_receives_money(): void
    {
        foreach (self::PAGES as $key => $component) {
            $page = $this->actingAs($this->operator)->get(route("sms.reports.{$key}"))->assertOk();
            $page->assertDontSee('₹');

            // The data itself, not just the screen: no currency format, no value or cost column.
            $json = json_encode(AnalyticsReport::find($key)->build($this->operator, []));
            $this->assertStringNotContainsString('currency', $json, "{$key}: operator data must not use the currency format");
            $this->assertStringNotContainsString('₹', $json);
            $this->assertStringNotContainsString('stock_value', $json);

            $columns = collect(AnalyticsReport::find($key)->tableColumns($this->operator, AnalyticsFilters::fromArray([])))->pluck('type');
            $this->assertNotContains('money', $columns->all(), "{$key}: operator table must have no money column");
        }
    }

    public function test_each_page_offers_bar_line_and_pie_charts(): void
    {
        foreach (self::PAGES as $key => $component) {
            foreach ([$this->admin, $this->operator] as $user) {
                $types = collect(AnalyticsReport::find($key)->build($user, [])['charts'])->pluck('type')->unique()->all();

                $this->assertContains('bar', $types, "{$key} for {$user->role?->value}: bar chart");
                $this->assertContains('line', $types, "{$key} for {$user->role?->value}: line chart");
                $this->assertTrue(in_array('pie', $types, true) || in_array('doughnut', $types, true), "{$key} for {$user->role?->value}: pie chart");
            }
        }
    }

    public function test_guest_is_sent_to_sign_in(): void
    {
        auth()->logout();

        foreach (array_keys(self::PAGES) as $key) {
            $this->get(route("sms.reports.{$key}"))->assertRedirect();
        }
    }

    public function test_filters_change_what_is_shown_and_junk_filters_are_dropped(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(ConsumptionAnalysis::class)
            ->assertSee('Extrusion')->assertSee('Moulding')
            ->set('filters.department', (string) $this->extrusion->id)
            ->assertSee('Department: Extrusion')
            ->set('filters.department', '')
            ->set('filters.machine', 'none')
            ->assertSee('Machine: Machine Not Specified')
            ->set('filters.bogus', 'x')
            ->assertSet('filters', ['fy' => (string) FinancialYear::current(), 'machine' => 'none'])
            ->call('resetFilters')
            ->assertSet('filters.fy', (string) FinancialYear::current());

        Livewire::test(StockAnalysis::class)->set('filters.item', (string) $this->bearing->id)->assertSee('Stock Level Over Time')->assertSee('Average Cost per Unit Over Time');
        Livewire::test(InwardAnalysis::class)->set('filters.item', (string) $this->bearing->id)->assertSee('Purchase Rate Over Time');
    }

    public function test_the_table_searches_sorts_and_pages(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(StockAnalysis::class)
            ->assertViewHas('table', fn ($t) => $t->total() === 2)
            // The charts also name items, so check the table's own row count rather than the page text.
            ->set('search', 'Bearing')->assertViewHas('table', fn ($t) => $t->total() === 1)
            ->set('search', '')
            ->call('sort', 'quantity')->assertSet('sortBy', 'quantity')->assertSet('sortDir', 'desc')
            ->call('sort', 'quantity')->assertSet('sortDir', 'asc')
            ->call('sort', 'nonsense')->assertSuccessful()
            ->set('perPage', 999)->assertSet('perPage', 10);

        Livewire::test(FinancialYearComparison::class)->call('sort', 'department')->assertSuccessful()->assertSee('Latest vs previous');
    }

    public function test_financial_year_compare_is_admin_only(): void
    {
        $this->actingAs($this->admin);
        Livewire::test(FinancialYearComparison::class)->assertSee('Compare financial years');

        $this->actingAs($this->operator);
        Livewire::test(FinancialYearComparison::class)->assertDontSee('Compare financial years')->assertDontSee('₹');
    }

    public function test_exports_download_and_the_operator_file_has_no_money(): void
    {
        $this->actingAs($this->admin);

        foreach (self::PAGES as $component) {
            Livewire::test($component)->call('exportExcel')->assertFileDownloaded()
                ->call('exportPdf', [], 'all')->assertFileDownloaded();
        }

        $this->assertDatabaseHas('audit_logs', ['action' => 'analytics.exported']);

        // The operator's workbook: read it back and look for any currency.
        $this->actingAs($this->operator);
        $file = AnalyticsExporter::exportReport(AnalyticsReport::find('consumption'), $this->operator, 'xlsx', [], 'filtered');
        $path = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($path, $file['content']);
        $sheet = IOFactory::load($path);
        $text = '';
        foreach ($sheet->getAllSheets() as $ws) {
            foreach ($ws->toArray() as $row) {
                $text .= implode(' ', array_map('strval', $row))."\n";
            }
        }
        @unlink($path);
        $this->assertStringNotContainsString('₹', $text);
        $this->assertStringContainsString('Consumption Analysis', $text);
    }

    public function test_item_trend_charts_appear_only_with_an_item_filter(): void
    {
        $titles = fn (string $key, array $filters) => array_column(AnalyticsReport::find($key)->build($this->admin, $filters)['charts'], 'title');

        $without = array_merge($titles('stock', []), $titles('inward', []));
        foreach (['Stock Level Over Time', 'Average Cost per Unit Over Time', 'Purchase Rate Over Time'] as $t) {
            $this->assertNotContains($t, $without);
        }

        $filters = ['fy' => 'all', 'item' => $this->bearing->id];
        // Each chart's title also names the item it is about.
        $this->assertContains('Stock Level Over Time — '.$this->bearing->code.' – Bearing', $titles('stock', $filters));
        $this->assertContains('Purchase Rate Over Time — '.$this->bearing->code.' – Bearing', $titles('inward', $filters));
    }

    public function test_the_reorder_chart_labels_out_of_stock_items_instead_of_a_blank_bar(): void
    {
        // Bearing has a minimum of 500 and holds 110; issue the rest so it is at zero.
        $this->outward($this->extrusion, $this->bearing, 110, null, 2);

        $charts = AnalyticsReport::find('stock')->build($this->admin, ['fy' => 'all'])['charts'];
        $labels = collect($charts)->flatMap(fn ($c) => $c['labels'])->implode('|');
        $this->assertStringContainsString('(out of stock)', $labels);
    }

    public function test_the_voucher_count_follows_every_consumption_filter(): void
    {
        $kpi = fn (array $f) => collect(AnalyticsReport::find('consumption')->build($this->admin, ['fy' => 'all'] + $f)['kpis'])->firstWhere('label', 'Outward vouchers')['value'];

        $this->assertSame('2', $kpi([]));
        $this->assertSame('1', $kpi(['item' => $this->bearing->id]));
        $this->assertSame('1', $kpi(['department' => $this->extrusion->id]));
        $this->assertSame('1', $kpi(['machine' => 'none']));
        $this->assertSame('1', $kpi(['category' => $this->bearing->category_id]));
    }

    public function test_the_annual_chart_shows_only_issues_when_a_department_is_chosen(): void
    {
        $annual = fn (array $f) => collect(AnalyticsReport::find('financial-year')->build($this->admin, ['compare' => [FinancialYear::current()]] + $f)['charts'])->firstWhere('key', 'annual');

        $this->assertCount(4, $annual([])['datasets']);
        $scoped = $annual(['department' => $this->extrusion->id]);
        $this->assertCount(1, $scoped['datasets']);
        $this->assertSame('Issued (Outward) value', $scoped['datasets'][0]['label']);
    }

    public function test_the_uom_filter_narrows_the_detail_tables_too(): void
    {
        $kg = Uom::create(['name' => 'Kg']);
        $rows = fn (string $key, int $uom) => AnalyticsReport::find($key)->tablePage($this->operator, AnalyticsFilters::fromArray(['fy' => 'all', 'uom' => $uom]), null, null, 'asc', 1, 25)->total();

        $this->assertSame(0, $rows('stock', $kg->id));
        $this->assertSame(0, $rows('inward', $kg->id));
        $this->assertGreaterThan(0, $rows('stock', $this->bearing->uom_id));
        $this->assertGreaterThan(0, $rows('inward', $this->bearing->uom_id));
    }

    public function test_the_consumption_table_can_be_regrouped_by_an_admin_only(): void
    {
        $rows = fn (User $u, string $group) => AnalyticsReport::find('consumption')->tablePage($u, AnalyticsFilters::fromArray(['fy' => 'all', 'group' => $group]), null, null, 'asc', 1, 25);

        $byDept = $rows($this->admin, 'department');
        $this->assertSame(['Extrusion', 'Moulding'], collect($byDept->items())->pluck('label')->sort()->values()->all());
        $this->assertSame(['label', 'net_value'], array_column(AnalyticsReport::find('consumption')->tableColumns($this->admin, AnalyticsFilters::fromArray(['group' => 'department'])), 'key'));
        $this->assertSame('Consumption by department', AnalyticsReport::find('consumption')->tableHeading($this->admin, AnalyticsFilters::fromArray(['group' => 'department'])));

        $byMachine = collect($rows($this->admin, 'department_machine')->items())->pluck('label')->all();
        $this->assertContains('Extrusion – Extruder 1', $byMachine);
        $this->assertContains('Moulding – Machine Not Specified', $byMachine);

        $this->assertSame(1, $rows($this->admin, 'month')->total() >= 1 ? 1 : 0);

        // An Operator asking for a grouping still gets the quantity-only detail table.
        $cols = array_column(AnalyticsReport::find('consumption')->tableColumns($this->operator, AnalyticsFilters::fromArray(['group' => 'department'])), 'key');
        $this->assertContains('item', $cols);
        $this->assertNotContains('net_value', $cols);
    }

    public function test_consumption_no_longer_offers_year_comparison_and_the_old_cost_centre_link_redirects(): void
    {
        $this->assertNotContains('compare', AnalyticsReport::find('consumption')->filterKeys());
        $this->assertContains('compare', AnalyticsReport::find('financial-year')->filterKeys());

        $this->get('/app/cost-centre/consumption')->assertRedirect('/app/reports/consumption');
    }

    public function test_navigation_links_to_the_new_report_pages(): void
    {
        $this->get(route('sms.home'))
            ->assertSee(route('sms.reports.stock'), false)
            ->assertSee(route('sms.reports.financial-year'), false);
    }
}
