<?php

namespace Tests\Feature;

use App\Enums\MovementType;
use App\Enums\VoucherStatus;
use App\Exceptions\StockException;
use App\Filament\Resources\OpeningStocks\Pages\CreateOpeningStock;
use App\Filament\Resources\OpeningStocks\Pages\ViewOpeningStock;
use App\Filament\Resources\StockMovements\StockMovementResource;
use App\Models\Category;
use App\Models\Item;
use App\Models\ItemBalance;
use App\Models\OpeningStock;
use App\Models\StockMovement;
use App\Models\Uom;
use App\Models\User;
use App\Services\OpeningStockService;
use App\Services\StockLedger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use LogicException;
use Tests\TestCase;

class OpeningStockTest extends TestCase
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

    private function item(string $name = 'Bearing'): Item
    {
        return Item::create(['name' => $name, 'category_id' => $this->category->id, 'uom_id' => $this->uom->id, 'min_stock' => 0]);
    }

    private function draft(array $lines, ?User $as = null, ?string $date = null): OpeningStock
    {
        $this->actingAs($as ?? $this->admin);
        $voucher = OpeningStock::create(['transaction_date' => $date ?? now()->toDateString()]);

        foreach ($lines as [$item, $qty, $value]) {
            $voucher->lines()->create(['item_id' => $item->id, 'quantity' => $qty, 'total_value' => $value]);
        }

        return $voucher;
    }

    public function test_draft_does_not_affect_stock(): void
    {
        $item = $this->item();
        $voucher = $this->draft([[$item, '10', '1000']]);

        $this->assertSame(VoucherStatus::Draft, $voucher->status);
        $this->assertMatchesRegularExpression('/^OS-\d{4}$/', $voucher->code);
        $this->assertSame(0, StockMovement::count());
        $this->assertNull(ItemBalance::find($item->id));
    }

    public function test_posting_creates_ledger_rows_balance_wac_and_audit(): void
    {
        $a = $this->item('A');
        $b = $this->item('B');
        $voucher = $this->draft([[$a, '10', '1000'], [$b, '4', '90']], $this->operator, now()->subDays(3)->toDateString());

        OpeningStockService::post($voucher, $this->operator);

        $voucher->refresh();
        $this->assertSame(VoucherStatus::Posted, $voucher->status);
        $this->assertSame($this->operator->id, $voucher->posted_by);
        $this->assertSame(2, StockMovement::where('source_id', $voucher->id)->count());

        $m = StockMovement::where('item_id', $a->id)->first();
        $this->assertSame(MovementType::OpeningStock, $m->movement_type);
        $this->assertSame(now()->subDays(3)->toDateString(), $m->transaction_date->toDateString()); // backdated
        $this->assertTrue($m->entered_at->isToday());                                               // real entry time
        $this->assertSame($this->operator->id, $m->created_by);
        $this->assertSame('100.000000', ItemBalance::find($a->id)->wac);
        $this->assertSame('22.500000', ItemBalance::find($b->id)->wac);
        $this->assertDatabaseHas('audit_logs', ['action' => 'openingstock.posted', 'subject_id' => $voucher->id]);
    }

    public function test_posting_is_atomic_when_one_line_is_invalid(): void
    {
        $good = $this->item('Good');
        $used = $this->item('Used');
        DB::transaction(fn () => StockLedger::receive($used, MovementType::Inward, OpeningStock::create(['transaction_date' => now()->toDateString()]), now()->toDateString(), '1', '10', $this->admin));
        $before = StockMovement::count();

        $voucher = $this->draft([[$good, '5', '50'], [$used, '5', '50']]);

        try {
            OpeningStockService::post($voucher, $this->admin);
            $this->fail('Expected StockException');
        } catch (StockException $e) {
            $this->assertStringContainsString('already has stock movements', $e->getMessage());
        }

        $this->assertSame($before, StockMovement::count());
        $this->assertNull(ItemBalance::find($good->id));
        $this->assertSame(VoucherStatus::Draft, $voucher->fresh()->status);
    }

    public function test_cannot_post_twice_or_enter_opening_stock_twice_for_an_item(): void
    {
        $item = $this->item();
        $first = $this->draft([[$item, '10', '100']]);
        OpeningStockService::post($first, $this->admin);

        $this->expectException(StockException::class);
        try {
            OpeningStockService::post($first->fresh(), $this->admin);
        } catch (AuthorizationException) {
            // posted vouchers are no longer postable by policy
            $second = $this->draft([[$item, '5', '50']]);
            OpeningStockService::post($second, $this->admin);
        }
    }

    public function test_future_date_and_unapproved_items_are_refused(): void
    {
        $item = $this->item();
        $future = $this->draft([[$item, '1', '1']], null, now()->addDay()->toDateString());

        try {
            OpeningStockService::post($future, $this->admin);
            $this->fail('future date should be refused');
        } catch (StockException) {
            $this->addToAssertionCount(1);
        }

        $this->actingAs($this->operator);
        $draftItem = $this->item('Operator item'); // Draft: not approved
        $voucher = $this->draft([[$draftItem, '1', '1']]);

        $this->expectException(StockException::class);
        OpeningStockService::post($voucher, $this->admin);
    }

    public function test_posted_voucher_cannot_be_edited_or_deleted(): void
    {
        $item = $this->item();
        $voucher = $this->draft([[$item, '10', '100']]);
        OpeningStockService::post($voucher, $this->admin);
        $voucher->refresh();

        try {
            $voucher->update(['notes' => 'tamper']);
            $this->fail('edit should be blocked');
        } catch (LogicException) {
            $this->addToAssertionCount(1);
        }

        try {
            $voucher->lines()->first()->update(['quantity' => 999]);
            $this->fail('line edit should be blocked');
        } catch (LogicException) {
            $this->addToAssertionCount(1);
        }

        $this->expectException(LogicException::class);
        $voucher->delete();
    }

    public function test_operator_cannot_post_someone_elses_draft_or_reverse(): void
    {
        $item = $this->item();
        $adminDraft = $this->draft([[$item, '10', '100']], $this->admin);

        $this->assertFalse($this->operator->can('post', $adminDraft));

        $ownDraft = $this->draft([[$this->item('Mine'), '3', '30']], $this->operator);
        $this->assertTrue($this->operator->can('post', $ownDraft));
        OpeningStockService::post($ownDraft, $this->operator);

        $this->assertFalse($this->operator->can('reverse', $ownDraft->fresh()));
        $this->assertFalse($this->operator->can('update', $ownDraft->fresh()));

        $this->expectException(AuthorizationException::class);
        OpeningStockService::reverse($ownDraft->fresh(), $this->operator, 'nope');
    }

    public function test_admin_reversal_keeps_original_and_zeroes_stock(): void
    {
        $item = $this->item();
        $voucher = $this->draft([[$item, '10', '100']]);
        OpeningStockService::post($voucher, $this->admin);

        OpeningStockService::reverse($voucher->fresh(), $this->admin, 'Wrong count');

        $voucher->refresh();
        $this->assertSame(VoucherStatus::Reversed, $voucher->status);
        $this->assertSame('Wrong count', $voucher->reversal_reason);
        $this->assertSame(2, StockMovement::where('item_id', $item->id)->count()); // original kept + reversal
        $this->assertSame('0.00', ItemBalance::find($item->id)->quantity);
        $reversal = StockMovement::where('movement_type', 'reversal')->first();
        $this->assertNotNull($reversal->reverses_movement_id);
        $this->assertSame('Wrong count', $reversal->reason);

        // The item may receive a corrected Opening Stock afterwards.
        $again = $this->draft([[$item, '12', '120']]);
        OpeningStockService::post($again, $this->admin);
        $this->assertSame('12.00', ItemBalance::find($item->id)->quantity);
    }

    public function test_reversal_requires_reason_and_is_blocked_by_later_movements(): void
    {
        $item = $this->item();
        $voucher = $this->draft([[$item, '10', '100']]);
        OpeningStockService::post($voucher, $this->admin);

        try {
            OpeningStockService::reverse($voucher->fresh(), $this->admin, '  ');
            $this->fail('reason required');
        } catch (StockException) {
            $this->addToAssertionCount(1);
        }

        DB::transaction(fn () => StockLedger::issue($item, MovementType::Outward, $voucher, now()->toDateString(), '2', $this->admin));

        $this->expectException(StockException::class);
        OpeningStockService::reverse($voucher->fresh(), $this->admin, 'late');
    }

    public function test_uom_is_locked_after_opening_stock(): void
    {
        $item = $this->item();
        OpeningStockService::post($this->draft([[$item, '1', '1']]), $this->admin);

        $item->uom_id = Uom::create(['name' => 'Kg'])->id;

        $this->expectException(LogicException::class);
        $item->save();
    }

    public function test_filament_form_creates_a_draft_with_server_set_ownership(): void
    {
        $item = $this->item();
        $this->actingAs($this->operator);

        Livewire::test(CreateOpeningStock::class)
            ->fillForm([
                'transaction_date' => now()->toDateString(),
                'lines' => [['item_id' => $item->id, 'quantity' => '10.50', 'total_value' => '1050.00']],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $voucher = OpeningStock::first();
        $this->assertSame(VoucherStatus::Draft, $voucher->status);
        $this->assertSame($this->operator->id, $voucher->created_by);
        $this->assertSame('10.50', $voucher->lines()->first()->quantity);
        $this->assertSame(0, StockMovement::count());
    }

    public function test_form_rejects_duplicate_items_and_non_positive_quantity(): void
    {
        $item = $this->item();
        $this->actingAs($this->operator);

        Livewire::test(CreateOpeningStock::class)
            ->fillForm([
                'transaction_date' => now()->toDateString(),
                'lines' => [
                    ['item_id' => $item->id, 'quantity' => '0', 'total_value' => '10'],
                    ['item_id' => $item->id, 'quantity' => '1', 'total_value' => '10'],
                ],
            ])
            ->call('create')
            ->assertHasFormErrors();

        $this->assertSame(0, OpeningStock::count());
    }

    public function test_operator_never_receives_monetary_data(): void
    {
        $item = $this->item();
        $voucher = $this->draft([[$item, '10', '4321.00']], $this->operator);
        OpeningStockService::post($voucher, $this->operator);

        $this->actingAs($this->operator);

        // Voucher page state and HTML carry no value.
        $view = Livewire::test(ViewOpeningStock::class, ['record' => $voucher->id]);
        $this->assertStringNotContainsString('4321', json_encode($view->get('data')));
        $this->assertStringNotContainsString('432.1', json_encode($view->get('data')));
        $view->assertDontSee('4321');

        // Ledger query for operators does not even select cost columns.
        $row = StockMovementResource::getEloquentQuery()->first();
        $this->assertArrayNotHasKey('unit_cost', $row->getAttributes());
        $this->assertArrayNotHasKey('value_after', $row->getAttributes());

        $this->get('/admin/stock-movements')->assertOk()->assertDontSee('4,321');
        $this->get('/admin/opening-stocks')->assertOk()->assertDontSee('4,321');
    }

    public function test_admin_can_see_values_on_the_ledger_and_voucher_list(): void
    {
        $item = $this->item();
        OpeningStockService::post($this->draft([[$item, '10', '4321.00']]), $this->admin);

        $this->get('/admin/stock-movements')->assertOk()->assertSee('4,321');
        $this->get('/admin/opening-stocks')->assertOk()->assertSee('4,321');
    }
}
