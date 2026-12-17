<?php

namespace Tests\Feature;

use App\Livewire\RecordPopup;
use App\Livewire\Stock\InwardIndex;
use App\Livewire\Stock\ItemDetailsPopup;
use App\Livewire\Stock\OutwardIndex;
use App\Models\Category;
use App\Models\Department;
use App\Models\Item;
use App\Models\Supplier;
use App\Models\Uom;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Item and supplier names open pop-ups from reports and registers; the registers filter by supplier, item and department. */
class RecordLinksTest extends TestCase
{
    use RefreshDatabase;

    private function item(): Item
    {
        $c = Category::create(['name' => 'Mech']);
        $c->forceFill(['status' => 'approved'])->save();
        $i = Item::create(['name' => 'Bearing', 'category_id' => $c->id, 'uom_id' => Uom::create(['name' => 'Nos'])->id, 'min_stock' => 2]);
        $i->forceFill(['status' => 'approved'])->save();

        return $i;
    }

    public function test_the_pop_up_host_opens_an_item_and_keeps_a_way_back(): void
    {
        $item = $this->item();

        Livewire::actingAs(User::factory()->admin()->create())->test(RecordPopup::class)
            ->dispatch('modal-open', modal: 'item', id: $item->id)
            ->assertSet('show', true)
            ->assertSet('kind', 'item')
            ->assertSee('Bearing')
            ->dispatch('modal-open', modal: 'supplier', id: Supplier::create(['name' => 'Sri Traders', 'contact_person' => 'Ravi', 'phone' => '+91 98765 43210', 'address' => 'Hyderabad'])->id, push: true)
            ->assertSet('kind', 'supplier')
            ->call('back')
            ->assertSet('kind', 'item');
    }

    public function test_the_pop_up_host_ignores_unknown_kinds(): void
    {
        Livewire::actingAs(User::factory()->admin()->create())->test(RecordPopup::class)
            ->dispatch('modal-open', modal: 'user', id: 1)
            ->assertSet('show', false);
    }

    public function test_the_item_pop_up_is_read_only_and_hides_money_from_operators(): void
    {
        $item = $this->item();

        Livewire::actingAs(User::factory()->create())->test(ItemDetailsPopup::class, ['item' => $item->id])
            ->assertSee('Bearing')
            ->assertDontSee('Current stock value')
            ->assertDontSee('Edit item details');
    }

    public function test_the_registers_filter_by_item_and_by_department_or_supplier(): void
    {
        $admin = User::factory()->admin()->create();
        $item = $this->item();

        Livewire::actingAs($admin)->test(InwardIndex::class)
            ->set('filters.item', (string) $item->id)->assertOk()
            ->set('filters.supplier', null)->assertOk();

        Livewire::actingAs($admin)->test(OutwardIndex::class)
            ->set('filters.item', (string) $item->id)
            ->set('filters.department', (string) Department::create(['name' => 'Press'])->id)->assertOk();
    }
}
