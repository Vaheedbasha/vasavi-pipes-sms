<?php

namespace Tests\Feature;

use App\Filament\Resources\Categories\Pages\ManageCategories;
use App\Filament\Widgets\ActionItemsWidget;
use App\Filament\Widgets\AdminStatsWidget;
use App\Filament\Widgets\LowStockWidget;
use App\Filament\Widgets\OperatorStatsWidget;
use App\Filament\Widgets\RecentMovementsWidget;
use App\Models\Category;
use App\Models\InwardTransaction;
use App\Models\Item;
use App\Models\StockVerification;
use App\Models\Supplier;
use App\Models\SupplierReturn;
use App\Models\Uom;
use App\Models\User;
use App\Services\DashboardData;
use App\Services\InwardService;
use App\Services\StockVerificationService;
use App\Services\SupplierReturnService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $operator;

    private Category $category;

    private Uom $uom;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->operator = User::factory()->create();
        $this->actingAs($this->admin);
        $this->category = Category::create(['name' => 'Mech']);
        $this->uom = Uom::create(['name' => 'Nos']);
    }

    private function item(string $name, int $min = 0): Item
    {
        return Item::create(['name' => $name, 'category_id' => $this->category->id, 'uom_id' => $this->uom->id, 'min_stock' => $min]);
    }

    private function receive(Item $item, string $qty, string $total): void
    {
        $supplier = Supplier::firstOrCreate(['name' => 'S'], ['contact_person' => 'R', 'phone' => '9876543210', 'address' => 'Hyd']);
        $inward = InwardTransaction::create(['supplier_id' => $supplier->id, 'invoice_number' => 'I'.random_int(1000, 999999), 'invoice_date' => now()->toDateString(), 'transaction_date' => now()->toDateString()]);
        $inward->lines()->create(['item_id' => $item->id, 'quantity' => $qty, 'line_total' => $total]);
        InwardService::post($inward, $this->admin);
    }

    public function test_low_stock_covers_zero_and_at_minimum_but_not_healthy_or_unthresholded_items(): void
    {
        $never = $this->item('No stock ever', 5);          // no balance row -> low
        $atMin = $this->item('At minimum', 5);
        $healthy = $this->item('Healthy', 5);
        $noMin = $this->item('No threshold', 0);
        $this->receive($atMin, '5', '50');
        $this->receive($healthy, '6', '60');

        $names = DashboardData::lowStockQuery()->pluck('name')->all();

        $this->assertEqualsCanonicalizing(['No stock ever', 'At minimum'], $names);
        $this->assertSame(2, DashboardData::lowStockCount());
        $this->assertNotContains($noMin->name, $names);
        unset($never, $healthy);
    }

    public function test_valuation_and_approval_queues_are_admin_only(): void
    {
        $item = $this->item('A');
        $this->receive($item, '10', '1234.50');

        $this->assertSame('1234.50', DashboardData::stockValuation($this->admin));

        foreach ([fn () => DashboardData::stockValuation($this->operator), fn () => DashboardData::pendingForAdmin($this->operator)] as $attempt) {
            try {
                $attempt();
                $this->fail('operator reached admin data');
            } catch (AuthorizationException) {
            }
        }
    }

    public function test_pending_counts_cover_masters_supplier_returns_and_verifications(): void
    {
        $this->actingAs($this->operator);
        $cat = Category::create(['name' => 'Op cat']);
        $cat->submit($this->operator);
        $item = Item::create(['name' => 'Op item', 'category_id' => $this->category->id, 'uom_id' => $this->uom->id, 'min_stock' => 0]);
        $item->submit($this->operator);

        $this->actingAs($this->admin);
        $stocked = $this->item('Stocked');
        $this->receive($stocked, '10', '100');
        $inward = InwardTransaction::firstOrFail();
        $return = SupplierReturn::create(['inward_transaction_id' => $inward->id, 'reason' => 'x']);
        $return->lines()->create(['inward_line_id' => $inward->lines()->first()->id, 'quantity' => 1]);
        SupplierReturnService::submit($return, $this->admin);

        $sv = StockVerification::create(['count_date' => now()->toDateString()]);
        $sv->lines()->create(['item_id' => $stocked->id, 'counted_quantity' => 9, 'reason' => 'x']);
        StockVerificationService::submit($sv, $this->admin);

        $p = DashboardData::pendingForAdmin($this->admin);
        $this->assertSame(1, $p['categories']);
        $this->assertSame(1, $p['items']);
        $this->assertSame(0, $p['suppliers']);
        $this->assertSame(1, $p['supplier_returns']);
        $this->assertSame(1, $p['stock_verifications']);
    }

    public function test_approval_queue_links_open_the_specific_pending_record(): void
    {
        $this->actingAs($this->operator);
        $cat = Category::create(['name' => 'Fasteners']);
        $cat->submit($this->operator);
        $other = Category::create(['name' => 'Valves']);
        $other->submit($this->operator);

        $this->actingAs($this->admin);
        $stocked = $this->item('Stocked');
        $this->receive($stocked, '10', '100');
        $inward = InwardTransaction::firstOrFail();
        $return = SupplierReturn::create(['inward_transaction_id' => $inward->id, 'reason' => 'x']);
        $return->lines()->create(['inward_line_id' => $inward->lines()->first()->id, 'quantity' => 1]);
        SupplierReturnService::submit($return, $this->admin);

        $html = Livewire::test(ActionItemsWidget::class)->assertSuccessful()->html();

        $this->assertStringContainsString('Fasteners', $html);
        $this->assertStringContainsString('tableSearch='.urlencode($cat->code), str_replace('&amp;', '&', $html));
        $this->assertStringContainsString('pending_approval', $html);
        $this->assertStringContainsString('/supplier-returns/'.$return->id, $html);

        $records = DashboardData::pendingRecordsForAdmin($this->admin);
        $this->assertEqualsCanonicalizing([$cat->code, $other->code], $records['categories']->pluck('code')->all());
        $this->assertSame($this->operator->name, $records['categories']->first()['by']);

        $this->expectException(AuthorizationException::class);
        DashboardData::pendingRecordsForAdmin($this->operator);
    }

    public function test_category_list_opens_filtered_to_the_one_pending_record(): void
    {
        $this->actingAs($this->operator);
        $cat = Category::create(['name' => 'Fasteners']);
        $cat->submit($this->operator);
        $other = Category::create(['name' => 'Valves']);
        $other->submit($this->operator);

        $this->actingAs($this->admin);
        Livewire::test(ManageCategories::class)
            ->filterTable('status', 'pending_approval')
            ->searchTable($cat->code)
            ->assertCanSeeTableRecords([$cat])
            ->assertCanNotSeeTableRecords([$other]);
    }

    public function test_drafts_are_scoped_to_the_operator_but_admin_sees_all(): void
    {
        $item = $this->item('A');
        $this->receive($item, '10', '100');

        $this->actingAs($this->operator);
        $mine = StockVerification::create(['count_date' => now()->toDateString()]);
        $this->actingAs($this->admin);
        $theirs = StockVerification::create(['count_date' => now()->toDateString()]);

        $operatorDrafts = DashboardData::drafts($this->operator);
        $this->assertSame([$mine->code], $operatorDrafts->pluck('code')->all());

        $adminDrafts = DashboardData::drafts($this->admin);
        $this->assertEqualsCanonicalizing([$mine->code, $theirs->code], $adminDrafts->pluck('code')->all());
    }

    public function test_my_submissions_show_pending_and_rejected_with_reason(): void
    {
        $this->actingAs($this->operator);
        $pending = Category::create(['name' => 'Pending one']);
        $pending->submit($this->operator);
        $rejected = Item::create(['name' => 'Rejected one', 'category_id' => $this->category->id, 'uom_id' => $this->uom->id, 'min_stock' => 0]);
        $rejected->submit($this->operator);
        $rejected->reject($this->admin, 'Duplicate of an existing item');

        $rows = DashboardData::mySubmissions($this->operator);

        $this->assertCount(2, $rows);
        $this->assertSame('Duplicate of an existing item', $rows->firstWhere('name', 'Rejected one')['reason']);
        $this->assertCount(0, DashboardData::mySubmissions($this->admin));
    }

    public function test_widgets_are_shown_to_the_right_role(): void
    {
        $this->actingAs($this->admin);
        $this->assertTrue(AdminStatsWidget::canView());
        $this->assertFalse(OperatorStatsWidget::canView());

        $this->actingAs($this->operator);
        $this->assertFalse(AdminStatsWidget::canView());
        $this->assertTrue(OperatorStatsWidget::canView());
    }

    public function test_dashboard_renders_for_both_roles_and_operator_never_sees_valuation(): void
    {
        $item = $this->item('Valuable', 3);
        $this->receive($item, '2', '987654.32');

        $this->actingAs($this->admin)->get('/admin')->assertOk()->assertSee('Stock valuation')->assertSee('987,654.32');

        $this->actingAs($this->operator)->get('/admin')
            ->assertOk()
            ->assertDontSee('Stock valuation')
            ->assertDontSee('987,654')
            ->assertSee('Low stock items')
            ->assertSee('Quick actions');
    }

    public function test_widget_components_render(): void
    {
        $item = $this->item('Low one', 5);
        $this->receive($item, '1', '10');

        foreach ([$this->admin, $this->operator] as $user) {
            $this->actingAs($user);
            Livewire::test(LowStockWidget::class)->assertSuccessful()->assertSee('Low one');
            Livewire::test(RecentMovementsWidget::class)->assertSuccessful()->assertSee('Low one');
            Livewire::test(ActionItemsWidget::class)->assertSuccessful();
        }
    }
}
