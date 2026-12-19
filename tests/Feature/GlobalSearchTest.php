<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Department;
use App\Models\InwardTransaction;
use App\Models\Item;
use App\Models\Supplier;
use App\Models\Uom;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The top-bar search finds records, follows each role's visibility, and never returns money. */
class GlobalSearchTest extends TestCase
{
    use RefreshDatabase;

    private function seedData(User $admin): array
    {
        $this->actingAs($admin);
        $cat = Category::create(['name' => 'Mechanical']);
        $cat->forceFill(['status' => 'approved'])->save();
        $item = Item::create(['name' => 'Ball Bearing', 'category_id' => $cat->id, 'uom_id' => Uom::create(['name' => 'Nos'])->id, 'min_stock' => 1]);
        $item->forceFill(['status' => 'approved'])->save();
        $secret = Item::create(['name' => 'Bearing Draft', 'category_id' => $cat->id, 'uom_id' => $item->uom_id, 'min_stock' => 1]);
        $secret->forceFill(['status' => 'draft'])->save();
        $supplier = Supplier::create(['name' => 'Bearing House', 'contact_person' => 'R', 'phone' => '9876543210', 'address' => 'Hyd']);
        $supplier->forceFill(['status' => 'approved'])->save();
        $v = InwardTransaction::create(['supplier_id' => $supplier->id, 'invoice_number' => 'BRG-77', 'invoice_date' => now()->toDateString(), 'transaction_date' => now()->toDateString()]);
        Department::create(['name' => 'Bearing Shop']);

        return [$item, $supplier, $v, $secret];
    }

    public function test_it_finds_items_suppliers_vouchers_and_masters_for_an_admin(): void
    {
        $admin = User::factory()->admin()->create();
        [, , $voucher] = $this->seedData($admin);

        $groups = collect($this->actingAs($admin)->getJson(route('sms.search', ['q' => 'bearing']))->assertOk()->json('results'))->pluck('group')->unique()->all();
        $this->assertEqualsCanonicalizing(['Item', 'Supplier', 'Department'], array_values(array_intersect($groups, ['Item', 'Supplier', 'Department'])));

        $byCode = $this->getJson(route('sms.search', ['q' => $voucher->code]))->json('results');
        $this->assertSame('Inward', $byCode[0]['group']);
        $byInvoice = $this->getJson(route('sms.search', ['q' => 'BRG-77']))->json('results');
        $this->assertSame($voucher->code, $byInvoice[0]['label']);

        // an item is also found through its category name
        $this->assertContains('Ball Bearing', array_column($this->getJson(route('sms.search', ['q' => 'Mechanical']))->json('results'), 'label'));
    }

    public function test_an_operator_does_not_see_unapproved_records_of_others_or_admin_only_masters(): void
    {
        $admin = User::factory()->admin()->create();
        $this->seedData($admin);
        $operator = User::factory()->create();

        $results = $this->actingAs($operator)->getJson(route('sms.search', ['q' => 'bearing']))->assertOk()->json('results');
        $labels = array_column($results, 'label');

        $this->assertContains('Ball Bearing', $labels);
        $this->assertNotContains('Bearing Draft', $labels);
        $this->assertNotContains('Bearing Shop', $labels);
        $this->assertStringNotContainsString('rate', strtolower(json_encode($results)));
    }

    public function test_short_text_returns_nothing_and_guests_are_turned_away(): void
    {
        $this->actingAs(User::factory()->admin()->create())->getJson(route('sms.search', ['q' => 'b']))->assertOk()->assertJson(['results' => []]);

        auth()->logout();
        $this->getJson(route('sms.search', ['q' => 'bearing']))->assertUnauthorized();
    }

    public function test_every_match_is_returned_not_just_the_first_few(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $cat = Category::create(['name' => 'Mechanical']);
        $uom = Uom::create(['name' => 'Nos']);
        foreach (range(1, 15) as $n) {
            Item::create(['name' => "Widget $n", 'category_id' => $cat->id, 'uom_id' => $uom->id, 'min_stock' => 1]);
        }

        $labels = array_column($this->getJson(route('sms.search', ['q' => 'widget']))->json('results'), 'label');

        $this->assertCount(15, $labels);
    }
}
