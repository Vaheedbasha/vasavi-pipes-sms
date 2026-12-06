<?php

namespace Tests\Feature;

use App\Enums\MovementType;
use App\Exceptions\StockException;
use App\Models\Category;
use App\Models\Item;
use App\Models\ItemBalance;
use App\Models\OpeningStock;
use App\Models\StockMovement;
use App\Models\Uom;
use App\Models\User;
use App\Services\StockLedger;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

class StockLedgerTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Item $item;

    private OpeningStock $source;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
        $this->item = Item::create([
            'name' => 'Bearing', 'category_id' => Category::create(['name' => 'Mech'])->id,
            'uom_id' => Uom::create(['name' => 'Nos'])->id, 'min_stock' => 0,
        ]);
        $this->source = OpeningStock::create(['transaction_date' => now()->toDateString()]);
    }

    private function receive(string $qty, string $value, MovementType $type = MovementType::Inward): StockMovement
    {
        return DB::transaction(fn () => StockLedger::receive($this->item, $type, $this->source, now()->toDateString(), $qty, $value, $this->admin));
    }

    private function issue(string $qty): StockMovement
    {
        return DB::transaction(fn () => StockLedger::issue($this->item, MovementType::Outward, $this->source, now()->toDateString(), $qty, $this->admin));
    }

    private function balance(): ItemBalance
    {
        return ItemBalance::findOrFail($this->item->id);
    }

    public function test_receive_sets_quantity_value_and_wac(): void
    {
        $m = $this->receive('10.00', '1000.00');

        $this->assertSame('10.00', $this->balance()->quantity);
        $this->assertSame('1000.000000', $this->balance()->stock_value);
        $this->assertSame('100.000000', $this->balance()->wac);
        $this->assertSame('10.00', $m->balance_after);
        $this->assertSame($this->admin->id, $m->created_by);
        $this->assertNotNull($m->entered_at);
    }

    public function test_wac_is_a_moving_weighted_average(): void
    {
        $this->receive('10.00', '1000.00');
        $this->receive('10.00', '1400.00');

        $this->assertSame('20.00', $this->balance()->quantity);
        $this->assertSame('2400.000000', $this->balance()->stock_value);
        $this->assertSame('120.000000', $this->balance()->wac);
    }

    public function test_issue_uses_current_wac_and_clearing_stock_leaves_no_residue(): void
    {
        $this->receive('3.00', '100.00'); // wac 33.333333...
        $out = $this->issue('1.00');

        $this->assertSame('33.333333', $out->unit_cost);
        $this->assertSame('2.00', $this->balance()->quantity);

        $this->issue('2.00');

        $this->assertSame('0.00', $this->balance()->quantity);
        $this->assertSame('0.000000', $this->balance()->stock_value);
        $this->assertSame('0.000000', $this->balance()->wac);
    }

    public function test_negative_stock_is_refused_and_nothing_is_written(): void
    {
        $this->receive('5.00', '500.00');
        $before = StockMovement::count();

        try {
            $this->issue('5.01');
            $this->fail('Expected StockException');
        } catch (StockException $e) {
            $this->assertStringContainsString('Insufficient stock', $e->getMessage());
        }

        $this->assertSame($before, StockMovement::count());
        $this->assertSame('5.00', $this->balance()->quantity);
    }

    public function test_balance_always_reconciles_with_the_ledger(): void
    {
        $this->receive('10.00', '1000.00');
        $this->receive('7.50', '900.00');
        $this->issue('4.25');
        $this->issue('3.00');

        $derived = StockLedger::derive($this->item);
        $this->assertSame($this->balance()->quantity, $derived['quantity']);
        $this->assertEquals((float) $this->balance()->stock_value, (float) $derived['stock_value']);
    }

    public function test_movements_are_immutable(): void
    {
        $movement = $this->receive('1.00', '10.00');

        try {
            $movement->update(['quantity_in' => 99]);
            $this->fail('update should be blocked');
        } catch (LogicException) {
            $this->assertSame('1.00', $movement->fresh()->quantity_in);
        }

        $this->expectException(LogicException::class);
        $movement->delete();
    }

    public function test_database_rejects_invalid_movement_rows_and_negative_balances(): void
    {
        try {
            DB::table('stock_movements')->insert([
                'item_id' => $this->item->id, 'movement_type' => 'inward', 'source_type' => 'x', 'source_id' => 1,
                'transaction_date' => now()->toDateString(), 'quantity_in' => 1, 'quantity_out' => 1, 'balance_after' => 0,
                'created_by' => $this->admin->id,
            ]);
            $this->fail('both-direction row should be rejected');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        $this->receive('1.00', '10.00');
        $this->expectException(QueryException::class);
        DB::table('item_balances')->where('item_id', $this->item->id)->update(['quantity' => -1]);
    }

    public function test_zero_or_negative_quantity_is_refused(): void
    {
        $this->expectException(StockException::class);
        $this->receive('0.00', '10.00');
    }
}
