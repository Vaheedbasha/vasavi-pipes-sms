<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\InwardTransaction;
use App\Models\Item;
use App\Models\Supplier;
use App\Models\Uom;
use App\Models\User;
use App\Services\DashboardData;
use App\Services\InwardService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    private function draftInward(): InwardTransaction
    {
        $supplier = Supplier::firstOrCreate(['name' => 'S'], ['contact_person' => 'R', 'phone' => '9876543210', 'address' => 'Hyd']);

        return InwardTransaction::create(['supplier_id' => $supplier->id, 'invoice_number' => 'D'.random_int(1000, 999999), 'invoice_date' => now()->toDateString(), 'transaction_date' => now()->toDateString()]);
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

    public function test_pending_counts_cover_the_master_approval_queues(): void
    {
        $this->actingAs($this->operator);
        $cat = Category::create(['name' => 'Op cat']);
        $cat->submit($this->operator);
        $item = Item::create(['name' => 'Op item', 'category_id' => $this->category->id, 'uom_id' => $this->uom->id, 'min_stock' => 0]);
        $item->submit($this->operator);

        $this->actingAs($this->admin);
        $p = DashboardData::pendingForAdmin($this->admin);
        $this->assertSame(1, $p['categories']);
        $this->assertSame(1, $p['items']);
        $this->assertSame(0, $p['suppliers']);
        $this->assertArrayNotHasKey('supplier_returns', $p);
        $this->assertArrayNotHasKey('stock_verifications', $p);
    }

    public function test_drafts_are_scoped_to_the_operator_but_admin_sees_all(): void
    {
        $item = $this->item('A');
        $this->receive($item, '10', '100');

        $this->actingAs($this->operator);
        $mine = $this->draftInward();
        $this->actingAs($this->admin);
        $theirs = $this->draftInward();

        $operatorDrafts = DashboardData::drafts($this->operator);
        $this->assertSame([$mine->id], $operatorDrafts->pluck('id')->all());

        $adminDrafts = DashboardData::drafts($this->admin);
        $this->assertEqualsCanonicalizing([$mine->id, $theirs->id], $adminDrafts->pluck('id')->all());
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
}
