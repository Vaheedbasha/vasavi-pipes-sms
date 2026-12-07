<?php

namespace Tests\Feature;

use App\Filament\Pages\FinancialYearComparison;
use App\Models\Category;
use App\Models\Department;
use App\Models\Item;
use App\Models\OpeningStock;
use App\Models\OutwardVoucher;
use App\Models\Uom;
use App\Models\User;
use App\Services\Analytics\AnalyticsFilters;
use App\Services\Analytics\ConsumptionAnalytics;
use App\Services\OpeningStockService;
use App\Services\OutwardService;
use App\Support\FinancialYear;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class AnalyticsStageThreeTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $operator;

    private Item $bearing;

    private Item $oil;

    private Department $ext;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->admin = User::factory()->admin()->create();
        $this->operator = User::factory()->create();
        $this->actingAs($this->admin);

        $nos = Uom::create(['name' => 'Nos']);
        $ltr = Uom::create(['name' => 'Ltr']);
        $this->bearing = Item::create(['name' => 'Bearing', 'category_id' => Category::create(['name' => 'Mechanical'])->id, 'uom_id' => $nos->id, 'min_stock' => 0]);
        $this->oil = Item::create(['name' => 'Oil', 'category_id' => Category::create(['name' => 'Lubricants'])->id, 'uom_id' => $ltr->id, 'min_stock' => 0]);
        $this->ext = Department::create(['name' => 'Extrusion']);

        $os = OpeningStock::create(['transaction_date' => now()->subDays(90)->toDateString()]);
        $os->lines()->create(['item_id' => $this->bearing->id, 'quantity' => 100, 'total_value' => 10000]);
        $os->lines()->create(['item_id' => $this->oil->id, 'quantity' => 100, 'total_value' => 5000]);
        OpeningStockService::post($os, $this->admin);
    }

    private function all(): AnalyticsFilters
    {
        return AnalyticsFilters::fromArray(['fy' => 'all']);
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

    public function test_financial_year_comparison_matches_per_year_consumption(): void
    {
        $this->outward($this->bearing, '10');

        $svc = new ConsumptionAnalytics($this->admin);
        $fy = FinancialYear::current();
        $thisYear = $svc->kpis($this->all()->withRange(...FinancialYear::range($fy)));
        $lastYear = $svc->kpis($this->all()->withRange(...FinancialYear::range($fy - 1)));

        $this->assertSame('1000.00', $thisYear['net_value']);
        $this->assertSame('0.00', $lastYear['net_value']);
    }

    public function test_pages_render_for_both_roles(): void
    {
        foreach ([$this->admin, $this->operator] as $user) {
            $this->actingAs($user);
            Livewire::test(FinancialYearComparison::class)->assertSuccessful();
        }
    }
}
