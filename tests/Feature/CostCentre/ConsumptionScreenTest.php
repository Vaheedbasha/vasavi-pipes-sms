<?php

namespace Tests\Feature\CostCentre;

use App\Livewire\CostCentre\Consumption;
use App\Models\Category;
use App\Models\Department;
use App\Models\Item;
use App\Models\Machine;
use App\Models\OpeningStock;
use App\Models\OutwardVoucher;
use App\Models\Uom;
use App\Models\User;
use App\Services\OpeningStockService;
use App\Services\OutwardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ConsumptionScreenTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $operator;

    private Department $extrusion;

    private Department $moulding;

    private Machine $machine;

    private Item $bearing;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->admin = User::factory()->admin()->create();
        $this->operator = User::factory()->create();
        $this->actingAs($this->admin);

        $this->bearing = Item::create(['name' => 'Bearing', 'category_id' => Category::create(['name' => 'Mech'])->id, 'uom_id' => Uom::create(['name' => 'Nos'])->id, 'min_stock' => 0]);
        $this->extrusion = Department::create(['name' => 'Extrusion']);
        $this->moulding = Department::create(['name' => 'Moulding']);
        $this->machine = Machine::create(['name' => 'Extruder 1']);
        $this->machine->syncDepartments([$this->extrusion->id]);

        $os = OpeningStock::create(['transaction_date' => now()->subDays(60)->toDateString()]);
        $os->lines()->create(['item_id' => $this->bearing->id, 'quantity' => 100, 'total_value' => 10000]);
        OpeningStockService::post($os, $this->admin);

        $this->outward($this->extrusion, 10, $this->machine); // 1,000
        $this->outward($this->moulding, 5);                    // 500, no machine
    }

    private function outward(Department $dept, int $qty, ?Machine $machine = null): void
    {
        $v = OutwardVoucher::create(['department_id' => $dept->id, 'transaction_date' => now()->subDays(3)->toDateString(), 'requested_by' => 'X']);
        $v->lines()->create(['item_id' => $this->bearing->id, 'quantity' => $qty, 'machine_id' => $machine?->id]);
        $path = 'outward-attachments/'.uniqid().'.pdf';
        Storage::disk('local')->put($path, "%PDF-1.4\n%%EOF");
        OutwardService::attachStored($v, $path, 'a.pdf', $this->admin);
        OutwardService::post($v, $this->admin);
    }

    public function test_admin_sees_consumption_totals_chart_and_rows(): void
    {
        $this->get(route('sms.cost-centre.consumption'))->assertOk()
            ->assertSee('Cost Centre Consumption')
            ->assertSee('₹1,500.00')
            ->assertSee('Extrusion')->assertSee('Moulding')
            ->assertSee('Machine Not Specified')
            ->assertSee('<canvas', false);
    }

    public function test_operator_is_refused_the_page_and_the_component(): void
    {
        $this->actingAs($this->operator);

        $this->get(route('sms.cost-centre.consumption'))->assertForbidden();
        Livewire::test(Consumption::class)->assertForbidden();
    }

    public function test_guest_is_sent_to_sign_in(): void
    {
        auth()->logout();

        $this->get(route('sms.cost-centre.consumption'))->assertRedirect();
    }

    public function test_view_by_and_filters_change_the_result(): void
    {
        Livewire::test(Consumption::class)
            ->set('group', 'department')
            ->assertSee('Extrusion')
            ->set('department', (string) $this->moulding->id)
            ->assertSee('₹500.00')->assertDontSee('₹1,500.00')
            ->set('department', '')
            ->set('machine', 'none')
            ->assertSee('₹500.00')->assertDontSee('₹1,500.00')
            ->set('machine', '')
            ->set('group', 'item')->assertSee('Bearing')
            ->set('group', 'category')->assertSee('Mech')
            ->set('group', 'month')->assertSee(now()->subDays(3)->format('M Y'));
    }

    public function test_date_range_excludes_outside_vouchers(): void
    {
        Livewire::test(Consumption::class)
            ->set('from', now()->subDays(1)->toDateString())
            ->assertSee('No consumption in the selected period and filters.')
            ->assertSee('No data for the selected filters.');
    }

    public function test_unknown_grouping_falls_back_instead_of_failing(): void
    {
        Livewire::test(Consumption::class)->set('group', 'bogus')->assertSuccessful()->assertSet('group', 'department_machine');
    }

    public function test_navigation_links_to_the_new_screen_for_admin_only(): void
    {
        $this->get(route('sms.home'))->assertSee(route('sms.cost-centre.consumption'), false);

        $this->actingAs($this->operator)->get(route('sms.home'))->assertDontSee('Cost Centre Consumption');
    }
}
