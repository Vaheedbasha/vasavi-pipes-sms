<?php

namespace Tests\Feature;

use App\Enums\MovementType;
use App\Models\Category;
use App\Models\Item;
use App\Models\StockMovement;
use App\Models\Uom;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Returns, Supplier Returns and Stock Verification were removed (docs/08), but the ledger keeps the rows they
 * posted. Those rows must stay readable everywhere the ledger is shown.
 */
class LegacyLedgerRowsTest extends TestCase
{
    use RefreshDatabase;

    public function test_ledger_rows_from_removed_modules_still_load_and_render(): void
    {
        $admin = User::factory()->admin()->create();
        $item = Item::create([
            'name' => 'Bearing', 'category_id' => Category::create(['name' => 'Mech'])->id,
            'uom_id' => Uom::create(['name' => 'Nos'])->id, 'min_stock' => 0,
        ]);

        foreach (['department_return' => 'App\Models\DepartmentReturn', 'supplier_return' => 'App\Models\SupplierReturn', 'adjustment' => 'App\Models\StockVerification'] as $type => $class) {
            DB::table('stock_movements')->insert([
                'item_id' => $item->id, 'movement_type' => $type, 'source_type' => $class, 'source_id' => 1,
                'transaction_date' => now()->toDateString(), 'quantity_in' => 1, 'quantity_out' => 0, 'balance_after' => 1,
                'created_by' => $admin->id,
            ]);
        }

        $movements = StockMovement::query()->with('source')->get();
        $this->assertCount(3, $movements);
        $movements->each(fn (StockMovement $m) => $this->assertNull($m->source));

        $this->actingAs($admin)->get(route('sms.stock.ledger'))->assertOk()->assertSee('Department Return');
    }

    public function test_the_type_filter_only_offers_removed_types_while_old_rows_exist(): void
    {
        $this->assertSame(['opening_stock', 'inward', 'outward', 'reversal'], array_map(fn ($t) => $t->value, MovementType::filterable()));

        $admin = User::factory()->admin()->create();
        $item = Item::create(['name' => 'Bearing', 'category_id' => Category::create(['name' => 'Mech'])->id, 'uom_id' => Uom::create(['name' => 'Nos'])->id, 'min_stock' => 0]);
        DB::table('stock_movements')->insert([
            'item_id' => $item->id, 'movement_type' => 'supplier_return', 'source_type' => 'App\Models\SupplierReturn', 'source_id' => 1,
            'transaction_date' => now()->toDateString(), 'quantity_in' => 0, 'quantity_out' => 1, 'balance_after' => 0, 'created_by' => $admin->id,
        ]);

        $this->assertContains('supplier_return', array_map(fn ($t) => $t->value, MovementType::filterable()));
        $this->assertNotContains('adjustment', array_map(fn ($t) => $t->value, MovementType::filterable()));
    }
}
