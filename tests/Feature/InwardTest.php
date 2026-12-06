<?php

namespace Tests\Feature;

use App\Enums\MovementType;
use App\Enums\VoucherStatus;
use App\Exceptions\StockException;
use App\Filament\Resources\InwardTransactions\Pages\CreateInwardTransaction;
use App\Filament\Resources\InwardTransactions\Pages\ViewInwardTransaction;
use App\Models\Category;
use App\Models\InwardTransaction;
use App\Models\Item;
use App\Models\ItemBalance;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\Uom;
use App\Models\User;
use App\Services\InwardService;
use App\Services\StockLedger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use LogicException;
use Tests\TestCase;

class InwardTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $operator;

    private Supplier $supplier;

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
        $this->supplier = $this->makeSupplier('Sri Hydraulics');
    }

    private function makeSupplier(string $name): Supplier
    {
        return Supplier::create(['name' => $name, 'contact_person' => 'R K', 'phone' => '9876543210', 'address' => 'Hyderabad']);
    }

    private function item(string $name = 'Bearing'): Item
    {
        return Item::create(['name' => $name, 'category_id' => $this->category->id, 'uom_id' => $this->uom->id, 'min_stock' => 0]);
    }

    /** @param array<int, array{0: Item, 1: string, 2: string}> $lines */
    private function draft(array $lines, array $attrs = [], ?User $as = null): InwardTransaction
    {
        $this->actingAs($as ?? $this->admin);
        $voucher = InwardTransaction::create($attrs + [
            'supplier_id' => $this->supplier->id,
            'invoice_number' => 'INV-'.random_int(1000, 999999),
            'invoice_date' => now()->toDateString(),
            'transaction_date' => now()->toDateString(),
        ]);

        foreach ($lines as [$item, $qty, $total]) {
            $voucher->lines()->create(['item_id' => $item->id, 'quantity' => $qty, 'line_total' => $total]);
        }

        return $voucher;
    }

    private function balance(Item $item): ItemBalance
    {
        return ItemBalance::findOrFail($item->id);
    }

    public function test_draft_does_not_affect_stock(): void
    {
        $item = $this->item();
        $voucher = $this->draft([[$item, '10', '1000']]);

        $this->assertSame(VoucherStatus::Draft, $voucher->status);
        $this->assertMatchesRegularExpression('/^INW-\d{4}$/', $voucher->code);
        $this->assertSame(0, StockMovement::count());
        $this->assertNull(ItemBalance::find($item->id));
    }

    public function test_posting_updates_stock_wac_and_records_everything(): void
    {
        $a = $this->item('A');
        $b = $this->item('B');
        $voucher = $this->draft([[$a, '10', '1000'], [$b, '4', '90']], [], $this->operator);

        InwardService::post($voucher, $this->operator);

        $voucher->refresh();
        $this->assertSame(VoucherStatus::Posted, $voucher->status);
        $this->assertSame($this->operator->id, $voucher->posted_by);
        $this->assertSame('100.000000', $this->balance($a)->wac);
        $this->assertSame('22.500000', $this->balance($b)->wac);

        $m = StockMovement::where('item_id', $a->id)->first();
        $this->assertSame(MovementType::Inward, $m->movement_type);
        $this->assertSame($this->operator->id, $m->created_by);
        $this->assertTrue($m->entered_at->isToday());
        $line = $voucher->lines()->where('item_id', $a->id)->first();
        $this->assertSame('100.000000', $line->unit_cost);
        $this->assertSame($this->uom->id, $line->uom_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'inwardtransaction.posted', 'subject_id' => $voucher->id]);
    }

    public function test_second_receipt_gives_moving_weighted_average(): void
    {
        $item = $this->item();
        InwardService::post($this->draft([[$item, '10', '1000']]), $this->admin);
        InwardService::post($this->draft([[$item, '10', '1400']]), $this->admin);

        $this->assertSame('20.00', $this->balance($item)->quantity);
        $this->assertSame('120.000000', $this->balance($item)->wac);
    }

    public function test_combined_invoice_total_must_match_manual_allocation(): void
    {
        $a = $this->item('A');
        $b = $this->item('B');

        $bad = $this->draft([[$a, '1', '600'], [$b, '1', '399.99']], ['invoice_total' => '1000']);
        try {
            InwardService::post($bad, $this->admin);
            $this->fail('Expected StockException');
        } catch (StockException $e) {
            $this->assertStringContainsString('do not add up', $e->getMessage());
            $this->assertStringContainsString('0.01', $e->getMessage());
        }
        $this->assertSame(0, StockMovement::count());
        $this->assertSame(VoucherStatus::Draft, $bad->fresh()->status);

        $good = $this->draft([[$a, '1', '600'], [$b, '1', '400']], ['invoice_total' => '1000']);
        InwardService::post($good, $this->admin);
        $this->assertSame(VoucherStatus::Posted, $good->fresh()->status);
    }

    public function test_without_invoice_total_the_line_totals_are_authoritative(): void
    {
        $item = $this->item();
        $voucher = $this->draft([[$item, '3', '10.01']]);

        InwardService::post($voucher, $this->admin);

        $this->assertSame('3.336666', $voucher->lines()->first()->unit_cost);
        $this->assertSame('10.010000', $this->balance($item)->stock_value);
    }

    public function test_posting_is_atomic_when_a_line_is_invalid(): void
    {
        $good = $this->item('Good');
        $off = $this->item('Off');
        $voucher = $this->draft([[$good, '5', '50'], [$off, '5', '50']]);
        $off->setActive(false);

        try {
            InwardService::post($voucher, $this->admin);
            $this->fail('Expected StockException');
        } catch (StockException) {
            $this->addToAssertionCount(1);
        }

        $this->assertSame(0, StockMovement::count());
        $this->assertNull(ItemBalance::find($good->id));
        $this->assertSame(VoucherStatus::Draft, $voucher->fresh()->status);
    }

    public function test_cannot_post_twice_and_unapproved_supplier_or_future_dates_are_refused(): void
    {
        $item = $this->item();
        $voucher = $this->draft([[$item, '1', '1']]);
        InwardService::post($voucher, $this->admin);

        try {
            InwardService::post($voucher->fresh(), $this->admin);
            $this->fail('should not post twice');
        } catch (AuthorizationException|StockException) {
            $this->addToAssertionCount(1);
        }

        $this->actingAs($this->operator);
        $pending = $this->makeSupplier('Operator supplier'); // Draft supplier
        $unapproved = $this->draft([[$item, '1', '1']], ['supplier_id' => $pending->id]);
        try {
            InwardService::post($unapproved, $this->admin);
            $this->fail('unapproved supplier');
        } catch (StockException $e) {
            $this->assertStringContainsString('supplier', $e->getMessage());
        }

        $future = $this->draft([[$item, '1', '1']], ['transaction_date' => now()->addDay()->toDateString()]);
        $this->expectException(StockException::class);
        InwardService::post($future, $this->admin);
    }

    public function test_backdated_inward_is_allowed_and_wac_follows_entry_order(): void
    {
        $item = $this->item();
        InwardService::post($this->draft([[$item, '10', '1000']]), $this->admin);

        $backdated = $this->draft([[$item, '10', '2000']], ['transaction_date' => now()->subDays(10)->toDateString()]);
        InwardService::post($backdated, $this->admin);

        $m = StockMovement::latest('id')->first();
        $this->assertSame(now()->subDays(10)->toDateString(), $m->transaction_date->toDateString());
        $this->assertTrue($m->entered_at->isToday());
        $this->assertSame('150.000000', $this->balance($item)->wac); // interim C3 policy: entry order, no recalculation
    }

    public function test_same_supplier_invoice_cannot_be_entered_twice(): void
    {
        $item = $this->item();
        $this->draft([[$item, '1', '1']], ['invoice_number' => 'A-1']);

        $this->expectException(QueryException::class);
        $this->draft([[$item, '1', '1']], ['invoice_number' => 'a-1']); // case-insensitive
    }

    public function test_same_invoice_number_is_fine_for_another_supplier_and_after_reversal(): void
    {
        $item = $this->item();
        $first = $this->draft([[$item, '1', '10']], ['invoice_number' => 'A-1']);
        $other = $this->draft([[$item, '1', '10']], ['invoice_number' => 'A-1', 'supplier_id' => $this->makeSupplier('Other')->id]);
        $this->assertNotNull($other->id);

        InwardService::post($first, $this->admin);
        InwardService::reverse($first->fresh(), $this->admin, 'Entered by mistake');

        $again = $this->draft([[$item, '1', '10']], ['invoice_number' => 'A-1']);
        $this->assertNotNull($again->id);
    }

    public function test_posted_voucher_is_immutable(): void
    {
        $item = $this->item();
        $voucher = $this->draft([[$item, '1', '10']]);
        InwardService::post($voucher, $this->admin);
        $voucher->refresh();

        foreach ([
            fn () => $voucher->update(['notes' => 'x']),
            fn () => $voucher->lines()->first()->update(['quantity' => 99]),
            fn () => $voucher->lines()->create(['item_id' => $item->id, 'quantity' => 1, 'line_total' => 1]),
            fn () => $voucher->delete(),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('Expected LogicException');
            } catch (LogicException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_operator_rights(): void
    {
        $item = $this->item();
        $adminDraft = $this->draft([[$item, '1', '1']], [], $this->admin);
        $this->assertFalse($this->operator->can('post', $adminDraft));

        $own = $this->draft([[$item, '2', '20']], [], $this->operator);
        $this->assertTrue($this->operator->can('post', $own));
        InwardService::post($own, $this->operator);

        $this->assertFalse($this->operator->can('reverse', $own->fresh()));
        $this->assertFalse($this->operator->can('update', $own->fresh()));
        $this->expectException(AuthorizationException::class);
        InwardService::reverse($own->fresh(), $this->operator, 'no');
    }

    public function test_reversal_restores_quantity_and_value_exactly(): void
    {
        $item = $this->item();
        InwardService::post($this->draft([[$item, '10', '1000']]), $this->admin);
        $before = ItemBalance::find($item->id)->only(['quantity', 'stock_value', 'wac']);

        $voucher = $this->draft([[$item, '3', '100'], [$item, '7', '333.33']]); // same item twice
        InwardService::post($voucher, $this->admin);
        $this->assertSame('20.00', $this->balance($item)->quantity);

        InwardService::reverse($voucher->fresh(), $this->admin, 'Supplier cancelled');

        $this->assertSame($before, ItemBalance::find($item->id)->only(['quantity', 'stock_value', 'wac']));
        $this->assertSame(VoucherStatus::Reversed, $voucher->fresh()->status);
        $this->assertSame(2, StockMovement::where('movement_type', 'reversal')->count());
        $this->assertSame(StockLedger::derive($item)['quantity'], $this->balance($item)->quantity);
    }

    public function test_reversal_needs_reason_and_is_blocked_by_later_movements(): void
    {
        $item = $this->item();
        $voucher = $this->draft([[$item, '10', '1000']]);
        InwardService::post($voucher, $this->admin);

        try {
            InwardService::reverse($voucher->fresh(), $this->admin, ' ');
            $this->fail('reason required');
        } catch (StockException) {
            $this->addToAssertionCount(1);
        }

        DB::transaction(fn () => StockLedger::issue($item, MovementType::Outward, $voucher, now()->toDateString(), '2', $this->admin));

        $this->expectException(StockException::class);
        InwardService::reverse($voucher->fresh(), $this->admin, 'late');
    }

    public function test_line_uom_is_the_items_uom_not_what_the_browser_sends(): void
    {
        $item = $this->item();
        $other = Uom::create(['name' => 'Kg']);
        $voucher = InwardTransaction::create([
            'supplier_id' => $this->supplier->id, 'invoice_number' => 'U-1',
            'invoice_date' => now()->toDateString(), 'transaction_date' => now()->toDateString(),
        ]);
        $line = $voucher->lines()->create(['item_id' => $item->id, 'quantity' => 1, 'line_total' => 1]);
        $line->forceFill(['uom_id' => $other->id])->save(); // attempt to tamper

        $this->assertSame($this->uom->id, $line->fresh()->uom_id);
    }

    public function test_changed_item_uom_blocks_posting_of_an_old_draft(): void
    {
        $item = $this->item();
        $voucher = $this->draft([[$item, '1', '1']]);
        $item->uom_id = Uom::create(['name' => 'Kg'])->id;
        $item->save(); // allowed: no stock movements yet

        $this->expectException(StockException::class);
        InwardService::post($voucher, $this->admin);
    }

    public function test_filament_form_creates_a_draft_and_validates(): void
    {
        $item = $this->item();
        $this->actingAs($this->operator);

        Livewire::test(CreateInwardTransaction::class)
            ->fillForm([
                'supplier_id' => $this->supplier->id,
                'invoice_number' => 'F-100',
                'invoice_date' => now()->toDateString(),
                'transaction_date' => now()->toDateString(),
                'lines' => [['item_id' => $item->id, 'quantity' => '10.50', 'line_total' => '1050.00']],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $voucher = InwardTransaction::first();
        $this->assertSame(VoucherStatus::Draft, $voucher->status);
        $this->assertSame($this->operator->id, $voucher->created_by);
        $this->assertSame(0, StockMovement::count());

        Livewire::test(CreateInwardTransaction::class)
            ->fillForm([
                'supplier_id' => $this->supplier->id,
                'invoice_number' => 'F-100',
                'invoice_date' => now()->toDateString(),
                'transaction_date' => now()->toDateString(),
                'lines' => [['item_id' => $item->id, 'quantity' => '0', 'line_total' => '-1']],
            ])
            ->call('create')
            ->assertHasFormErrors();
        $this->assertSame(1, InwardTransaction::count());
    }

    public function test_operator_never_receives_monetary_data(): void
    {
        $item = $this->item();
        $voucher = $this->draft([[$item, '10', '4321.00']], ['invoice_total' => '4321.00'], $this->operator);
        InwardService::post($voucher, $this->operator);

        $this->actingAs($this->operator);
        $view = Livewire::test(ViewInwardTransaction::class, ['record' => $voucher->id]);
        $json = json_encode($view->get('data'));
        $this->assertStringNotContainsString('4321', $json);
        $this->assertStringNotContainsString('432.1', $json);
        $view->assertDontSee('4321')->assertDontSee('4,321');

        $this->get('/admin/inward-transactions')->assertOk()->assertDontSee('4,321');
        $this->get('/admin/stock-movements')->assertOk()->assertDontSee('4,321');

        $this->actingAs($this->admin);
        $this->get('/admin/inward-transactions')->assertOk()->assertSee('4,321');
    }
}
