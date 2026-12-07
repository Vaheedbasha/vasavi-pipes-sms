<?php

namespace Tests\Feature\Stock;

use App\Enums\VoucherStatus;
use App\Livewire\Stock\OpeningStockForm;
use App\Livewire\Stock\OpeningStockImport;
use App\Livewire\Stock\OpeningStockIndex;
use App\Livewire\Stock\OpeningStockShow;
use App\Livewire\Stock\StockLedger;
use App\Models\Category;
use App\Models\Item;
use App\Models\ItemBalance;
use App\Models\OpeningStock;
use App\Models\Uom;
use App\Models\User;
use App\Services\OpeningStockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Tests\TestCase;

class OpeningStockScreensTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $operator;

    private Item $bearing;

    private Item $belt;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
        $this->operator = User::factory()->create();
        $this->actingAs($this->admin);
        $cat = Category::create(['name' => 'Mech']);
        $nos = Uom::create(['name' => 'Nos']);
        $this->bearing = Item::create(['name' => 'Bearing', 'category_id' => $cat->id, 'uom_id' => $nos->id, 'min_stock' => 1]);
        $this->belt = Item::create(['name' => 'Belt', 'category_id' => $cat->id, 'uom_id' => $nos->id, 'min_stock' => 1]);
    }

    private function draft(?User $as = null): OpeningStock
    {
        $this->actingAs($as ?? $this->admin);
        $v = OpeningStock::create(['transaction_date' => now()->toDateString()]);
        $v->lines()->create(['item_id' => $this->bearing->id, 'quantity' => '10', 'total_value' => '1000']);

        return $v;
    }

    public function test_pages_open_for_both_roles_and_guests_are_sent_to_sign_in(): void
    {
        auth()->logout();
        $this->get(route('sms.stock.opening'))->assertRedirect(route('sms.login'));

        foreach ([$this->admin, $this->operator] as $user) {
            foreach (['sms.stock.opening', 'sms.stock.opening.create', 'sms.stock.opening.import', 'sms.stock.ledger'] as $name) {
                $this->actingAs($user)->get(route($name))->assertOk();
            }
        }
    }

    public function test_form_validates_and_saves_a_draft_without_touching_stock(): void
    {
        Livewire::actingAs($this->operator)->test(OpeningStockForm::class)
            ->set('lines.0.item_id', '')->call('save')->assertHasErrors(['lines.0.item_id', 'lines.0.quantity', 'lines.0.total_value'])
            ->set('transaction_date', now()->addDay()->toDateString())->set('lines.0.item_id', (string) $this->bearing->id)
            ->set('lines.0.quantity', '5')->set('lines.0.total_value', '500')->call('save')->assertHasErrors(['transaction_date'])
            ->set('transaction_date', now()->toDateString())
            ->call('addLine')->set('lines.1.item_id', (string) $this->bearing->id)->set('lines.1.quantity', '1')->set('lines.1.total_value', '1')
            ->call('save')->assertHasErrors(['lines.0.item_id'])
            ->call('removeLine', 1)->call('save')->assertHasNoErrors();

        $voucher = OpeningStock::firstOrFail();
        $this->assertSame(VoucherStatus::Draft, $voucher->status);
        $this->assertSame($this->operator->id, $voucher->created_by);
        $this->assertSame(1, $voucher->lines()->count());
        $this->assertNull(ItemBalance::find($this->bearing->id), 'A draft never affects stock');
    }

    public function test_editing_a_draft_replaces_its_lines_and_posted_vouchers_cannot_be_edited(): void
    {
        $v = $this->draft();

        Livewire::actingAs($this->admin)->test(OpeningStockForm::class, ['id' => $v->id])
            ->assertSet('lines.0.quantity', '10')
            ->set('lines.0.item_id', (string) $this->belt->id)->set('lines.0.quantity', '4')->set('lines.0.total_value', '80')
            ->call('save')->assertHasNoErrors();

        $this->assertSame($this->belt->id, $v->lines()->first()->item_id);

        OpeningStockService::post($v->fresh(), $this->admin);

        $this->actingAs($this->admin)->get(route('sms.stock.opening.edit', $v->id))->assertForbidden();
    }

    public function test_operator_cannot_edit_someone_elses_draft(): void
    {
        $v = $this->draft($this->admin);

        $this->actingAs($this->operator)->get(route('sms.stock.opening.edit', $v->id))->assertForbidden();
        $this->actingAs($this->operator)->get(route('sms.stock.opening.show', $v->id))->assertOk();
    }

    public function test_post_updates_stock_and_ledger_then_admin_reverses_with_a_reason(): void
    {
        $v = $this->draft();

        Livewire::actingAs($this->admin)->test(OpeningStockShow::class, ['id' => $v->id])->call('post');

        $this->assertSame(VoucherStatus::Posted, $v->fresh()->status);
        $this->assertSame('10.00', (string) ItemBalance::find($this->bearing->id)->quantity);

        Livewire::actingAs($this->admin)->test(OpeningStockShow::class, ['id' => $v->id])
            ->call('openReverse')->set('reverseReason', '')->call('saveReverse')->assertHasErrors(['reverseReason'])
            ->set('reverseReason', 'Wrong count')->call('saveReverse')->assertHasNoErrors();

        $this->assertSame(VoucherStatus::Reversed, $v->fresh()->status);
        $this->assertSame('0.00', (string) ItemBalance::find($this->bearing->id)->quantity);
        $this->assertDatabaseHas('audit_logs', ['action' => 'openingstock.reversed']);
    }

    public function test_operator_can_post_own_draft_but_cannot_reverse_and_sees_no_money(): void
    {
        $v = $this->draft($this->operator);

        Livewire::actingAs($this->operator)->test(OpeningStockShow::class, ['id' => $v->id])->call('post');
        $this->assertSame(VoucherStatus::Posted, $v->fresh()->status);

        Livewire::actingAs($this->operator)->test(OpeningStockShow::class, ['id' => $v->id])->call('openReverse')->assertForbidden();

        Livewire::actingAs($this->operator)->test(OpeningStockShow::class, ['id' => $v->id])
            ->assertSee('Bearing')->assertDontSee('Total value')->assertDontSee('Unit cost')->assertDontSee('₹');
        Livewire::actingAs($this->operator)->test(OpeningStockIndex::class)->assertSee($v->code)->assertDontSee('Total value')->assertDontSee('₹');
        Livewire::actingAs($this->admin)->test(OpeningStockShow::class, ['id' => $v->id])->assertSee('₹1,000.00');
    }

    public function test_deleting_a_draft_goes_to_the_recycle_bin_and_a_posted_voucher_cannot_be_deleted(): void
    {
        $draft = $this->draft();
        Livewire::actingAs($this->admin)->test(OpeningStockShow::class, ['id' => $draft->id])->call('deleteDraft')->assertRedirect(route('sms.stock.opening'));
        $this->assertDatabaseMissing('opening_stocks', ['id' => $draft->id]);
        $this->assertDatabaseHas('recycle_bin_items', ['label' => $draft->code]);

        $posted = $this->draft();
        OpeningStockService::post($posted, $this->admin);
        Livewire::actingAs($this->admin)->test(OpeningStockShow::class, ['id' => $posted->id])->call('deleteDraft')->assertForbidden();
        $this->assertDatabaseHas('opening_stocks', ['id' => $posted->id]);
    }

    public function test_posting_failure_is_reported_not_thrown(): void
    {
        $v = $this->draft();
        $v->lines()->get()->each->delete();

        Livewire::actingAs($this->admin)->test(OpeningStockShow::class, ['id' => $v->id])->call('post')->assertHasNoErrors();
        $this->assertSame(VoucherStatus::Draft, $v->fresh()->status);
    }

    public function test_import_previews_rejects_and_creates_one_draft(): void
    {
        $csv = "Item Code,Quantity,Total Value\n{$this->bearing->code},10,1000\nNOPE-1,5,50\n{$this->belt->code},abc,10\n";
        $file = UploadedFile::fake()->createWithContent('opening.csv', $csv);

        $c = Livewire::actingAs($this->admin)->test(OpeningStockImport::class)
            ->set('file', $file)->call('validateFile')->assertHasNoErrors();

        $preview = $c->get('preview');
        $this->assertCount(1, $preview['valid']);
        $this->assertCount(2, $preview['errors']);
        $this->assertSame(0, OpeningStock::count(), 'Validating never creates anything');

        $c->call('createDraft');

        $voucher = OpeningStock::firstOrFail();
        $this->assertSame(VoucherStatus::Draft, $voucher->status);
        $this->assertSame(1, $voucher->lines()->count());
        $this->assertNull(ItemBalance::find($this->bearing->id));
    }

    public function test_import_rejects_a_wrong_file_type_and_a_future_date(): void
    {
        Livewire::actingAs($this->admin)->test(OpeningStockImport::class)
            ->set('file', UploadedFile::fake()->create('x.pdf', 10, 'application/pdf'))->call('validateFile')->assertHasErrors(['file']);

        Livewire::actingAs($this->admin)->test(OpeningStockImport::class)
            ->set('file', UploadedFile::fake()->createWithContent('o.csv', "Item Code,Quantity,Total Value\n"))
            ->set('transaction_date', now()->addDay()->toDateString())->call('validateFile')->assertHasErrors(['transaction_date']);
    }

    public function test_ledger_lists_movements_hides_costs_from_operators_and_filters(): void
    {
        $v = $this->draft();
        OpeningStockService::post($v, $this->admin);

        $admin = Livewire::actingAs($this->admin)->test(StockLedger::class)->assertSee('Bearing')->assertSee('Unit cost');
        $this->assertCount(1, $admin->viewData('rows'));

        $op = Livewire::actingAs($this->operator)->test(StockLedger::class)->assertSee('Bearing')->assertDontSee('Unit cost')->assertDontSee('₹');
        $first = $op->viewData('rows')->first();
        $this->assertArrayNotHasKey('unit_cost', $first->getAttributes());
        $this->assertArrayNotHasKey('value_after', $first->getAttributes());

        $c = Livewire::actingAs($this->admin)->test(StockLedger::class)->set('filters.type', 'inward');
        $this->assertCount(0, $c->viewData('rows'));
        $c->set('filters.type', 'opening_stock')->set('filters.item', (string) $this->belt->id);
        $this->assertCount(0, $c->viewData('rows'));
        $c->set('filters.item', (string) $this->bearing->id)->set('search', 'Bear');
        $this->assertCount(1, $c->viewData('rows'));
    }
}
