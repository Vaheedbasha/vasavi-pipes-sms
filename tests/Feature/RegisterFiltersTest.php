<?php

namespace Tests\Feature;

use App\Livewire\Stock\InwardIndex;
use App\Models\Category;
use App\Models\InwardTransaction;
use App\Models\Item;
use App\Models\Supplier;
use App\Models\Uom;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** The Inward register's searchable dropdowns really narrow the list, and search also matches item and category. */
class RegisterFiltersTest extends TestCase
{
    use RefreshDatabase;

    public function test_item_filter_and_supplier_item_and_category_search_narrow_the_list(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $uom = Uom::create(['name' => 'Nos']);
        $mech = Category::create(['name' => 'Mechanical']);
        $elec = Category::create(['name' => 'Electrical']);
        $bearing = Item::create(['name' => 'Bearing', 'category_id' => $mech->id, 'uom_id' => $uom->id, 'min_stock' => 1]);
        $fuse = Item::create(['name' => 'Fuse', 'category_id' => $elec->id, 'uom_id' => $uom->id, 'min_stock' => 1]);
        $a = Supplier::create(['name' => 'Alpha Traders', 'contact_person' => 'R', 'phone' => '9876543210', 'address' => 'Hyd']);
        $b = Supplier::create(['name' => 'Beta Stores', 'contact_person' => 'R', 'phone' => '9876543211', 'address' => 'Hyd']);

        foreach ([[$a, $bearing], [$b, $fuse]] as $n => [$supplier, $item]) {
            $v = InwardTransaction::create(['supplier_id' => $supplier->id, 'invoice_number' => 'I'.$n, 'invoice_date' => now()->toDateString(), 'transaction_date' => now()->toDateString()]);
            $v->lines()->create(['item_id' => $item->id, 'quantity' => '5', 'line_total' => '100']);
        }

        $page = Livewire::actingAs($admin)->test(InwardIndex::class)
            ->assertSet('filters.item', '')
            ->assertSet('filters.supplier', '')
            ->assertSee('Alpha Traders')->assertSee('Beta Stores');

        $page->set('filters.supplier', (string) $a->id)->assertSee('Alpha Traders')->assertDontSee('Beta Stores')
            ->set('filters.supplier', null)->assertSee('Beta Stores');

        $page->set('search', 'Alpha')->assertSee('Alpha Traders')->assertDontSee('Beta Stores')
            ->set('search', '')->assertSee('Beta Stores')
            ->set('filters.item', (string) $fuse->id)->assertSee('Beta Stores')->assertDontSee('Alpha Traders')
            ->set('filters.item', null)
            ->set('search', 'Electrical')->assertSee('Beta Stores')->assertDontSee('Alpha Traders')
            ->set('search', 'Bearing')->assertSee('Alpha Traders')->assertDontSee('Beta Stores');
    }
}
