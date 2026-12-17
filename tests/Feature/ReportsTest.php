<?php

namespace Tests\Feature;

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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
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

    public function test_current_stock_status_separates_out_of_stock_from_low_and_ok(): void
    {
        Item::create(['name' => 'Gasket', 'category_id' => $this->bearing->category_id, 'uom_id' => $this->bearing->uom_id, 'min_stock' => 5]);

        $rows = ReportRegistry::find('current-stock')->paginate($this->admin, [], null, null, 'asc', 1, 25)->items();
        $status = collect($rows)->pluck('stock_status', 'name');

        $this->assertSame('Low', $status['Bearing']);          // 40 on hand, minimum 50
        $this->assertSame('OK', $status['Oil']);               // no minimum set
        $this->assertSame('Out of stock', $status['Gasket']);  // minimum 5, nothing on hand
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
                // Link ids (_link_*) are hidden helpers for the pop-up links; every other key must be a permitted column.
                $this->assertSame(array_keys($columns), array_values(array_filter(array_keys($row), fn ($k) => ! str_starts_with($k, '_link_'))));
            }
        }

        $adminCols = ReportRegistry::find('current-stock')->columns($this->admin);
        $this->assertArrayHasKey('stock_value', $adminCols);
        $this->assertArrayNotHasKey('stock_value', ReportRegistry::find('current-stock')->columns($this->operator));
    }

    public function test_every_report_runs_for_admin(): void
    {
        foreach (ReportRegistry::all() as $report) {
            $this->assertNotNull($report->paginate($this->admin, [], null, null, 'asc', 1, 10), $report->key());
        }
    }
}
