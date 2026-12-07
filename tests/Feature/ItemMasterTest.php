<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Item;
use App\Models\Uom;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use LogicException;
use Tests\TestCase;

class ItemMasterTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;

    private Uom $uom;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->admin()->create());
        $this->category = Category::create(['name' => 'Pneumatic']);
        $this->uom = Uom::create(['name' => 'Nos']);
    }

    private function data(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Air hose 8mm',
            'category_id' => $this->category->id,
            'uom_id' => $this->uom->id,
            'min_stock' => 5,
        ], $overrides);
    }

    private function actingAsOperatorAndMake(User $operator, callable $make): mixed
    {
        $this->actingAs($operator);

        return $make();
    }

    public function test_uom_is_locked_once_item_has_stock_movements(): void
    {
        $item = Item::create($this->data());
        $kg = Uom::create(['name' => 'Kg']);

        // Free to change while there are no movements.
        $item->uom_id = $kg->id;
        $item->save();
        $this->assertSame($kg->id, $item->fresh()->uom_id);

        $locked = new class extends Item
        {
            protected $table = 'items';

            public function hasStockMovements(): bool
            {
                return true;
            }
        };
        $row = $locked->newQuery()->find($item->id);
        $row->uom_id = $this->uom->id;

        $this->expectException(LogicException::class);
        $row->save();
    }

    public function test_item_has_no_stock_or_cost_columns(): void
    {
        $columns = Schema::getColumnListing('items');

        foreach (['current_stock', 'stock', 'wac', 'cost', 'unit_cost', 'price', 'quantity'] as $forbidden) {
            $this->assertNotContains($forbidden, $columns);
        }
    }

    public function test_item_name_whitespace_is_normalised(): void
    {
        $item = Item::create($this->data(['name' => '  Air   hose   8mm ']));

        $this->assertSame('Air hose 8mm', $item->name);
    }
}
