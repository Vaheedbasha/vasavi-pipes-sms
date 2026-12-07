<?php

namespace Tests\Feature\Dashboard;

use App\Enums\ApprovalStatus;
use App\Livewire\Home;
use App\Models\Category;
use App\Models\Department;
use App\Models\InwardTransaction;
use App\Models\Item;
use App\Models\OpeningStock;
use App\Models\OutwardVoucher;
use App\Models\Supplier;
use App\Models\Uom;
use App\Models\User;
use App\Services\DashboardData;
use App\Services\InwardService;
use App\Services\OpeningStockService;
use App\Services\OutwardService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class DashboardScreenTest extends TestCase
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

        $nos = Uom::create(['name' => 'Nos']);
        $mech = Category::create(['name' => 'Mechanical']);
        $bearing = Item::create(['name' => 'Bearing', 'category_id' => $mech->id, 'uom_id' => $nos->id, 'min_stock' => 500]);
        $supplier = Supplier::create(['name' => 'Sri Traders', 'contact_person' => 'R', 'phone' => '9876543210', 'address' => 'Hyd']);
        $dept = Department::create(['name' => 'Extrusion']);

        $os = OpeningStock::create(['transaction_date' => now()->subDays(60)->toDateString()]);
        $os->lines()->create(['item_id' => $bearing->id, 'quantity' => 100, 'total_value' => 10000]);
        OpeningStockService::post($os, $this->admin);

        $in = InwardTransaction::create(['supplier_id' => $supplier->id, 'invoice_number' => 'S1', 'invoice_date' => now()->toDateString(), 'transaction_date' => now()->toDateString()]);
        $in->lines()->create(['item_id' => $bearing->id, 'quantity' => 40, 'line_total' => 4400]);
        InwardService::post($in, $this->admin);

        $v = OutwardVoucher::create(['department_id' => $dept->id, 'transaction_date' => now()->toDateString(), 'requested_by' => 'X']);
        $v->lines()->create(['item_id' => $bearing->id, 'quantity' => 30]);
        $path = 'outward-attachments/'.uniqid().'.pdf';
        Storage::disk('local')->put($path, "%PDF-1.4\n%%EOF");
        OutwardService::attachStored($v, $path, 'a.pdf', $this->admin);
        OutwardService::post($v, $this->admin);

        // A record waiting for approval, submitted by the operator.
        $this->actingAs($this->operator);
        Category::create(['name' => 'Gaskets'])->forceFill(['status' => ApprovalStatus::PendingApproval])->save();
    }

    public function test_admin_sees_money_approvals_charts_and_movements(): void
    {
        $this->actingAs($this->admin)->get(route('sms.home'))->assertOk()
            ->assertSee('Stock value')
            ->assertSee('₹')
            ->assertSee('Items below minimum')
            ->assertSee('Pending approvals')
            ->assertSee('Inward vs Outward')
            ->assertSee('Top consumption by department')
            ->assertSee('Recent stock movements')
            ->assertSee('<canvas', false)
            ->assertSee(route('sms.masters.categories', ['filters' => ['status' => 'pending_approval']]), false);
    }

    public function test_operator_sees_the_same_without_any_money_or_approval_queue(): void
    {
        $page = $this->actingAs($this->operator)->get(route('sms.home'))->assertOk();

        $page->assertDontSee('₹')->assertDontSee('Stock value')->assertDontSee('Pending approvals')
            ->assertSee('Items below minimum')->assertSee('Inward vs Outward')->assertSee('Top consumption by department')->assertSee('Recent stock movements')
            ->assertSee('Running low')->assertSee('<canvas', false);
    }

    public function test_the_operators_figures_carry_no_value_at_all(): void
    {
        $flow = DashboardData::monthFlow($this->operator);
        $this->assertSame('vouchers', $flow['by']);
        // One posted inward voucher and one outward voucher this month, counted, not valued.
        $this->assertEquals(1, $flow['inward_total']);
        $this->assertEquals(1, $flow['outward_total']);

        $admin = DashboardData::monthFlow($this->admin);
        $this->assertSame('value', $admin['by']);
        $this->assertEquals(4400, $admin['inward_total']);

        $this->expectException(AuthorizationException::class);
        DashboardData::stockValuation($this->operator);
    }

    public function test_operator_movements_never_load_value_columns(): void
    {
        $this->actingAs($this->operator);
        $html = Livewire::test(Home::class)->assertSuccessful()->html();

        $this->assertStringNotContainsString('₹', $html);
        $this->assertStringNotContainsString('value_change', $html);
    }

    public function test_the_department_chart_period_can_be_switched(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(Home::class)->assertSee('Extrusion')
            ->call('$set', 'period', 'fy')->assertSee('FY ')->assertSee('Extrusion')
            ->set('period', 'junk')->assertSuccessful();
    }

    public function test_quick_actions_follow_permissions(): void
    {
        $this->actingAs($this->admin)->get(route('sms.home'))->assertSee('New outward')->assertSee('New inward');
        $this->actingAs($this->operator)->get(route('sms.home'))->assertSee('New outward')->assertSee('New inward');
    }

    public function test_an_empty_system_still_renders(): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        foreach (['stock_movements', 'item_balances', 'outward_lines', 'outward_vouchers', 'inward_lines', 'inward_transactions'] as $t) {
            DB::table($t)->delete();
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        foreach ([$this->admin, $this->operator] as $user) {
            $this->actingAs($user)->get(route('sms.home'))->assertOk()->assertSee('No stock movements yet.');
        }
    }
}
