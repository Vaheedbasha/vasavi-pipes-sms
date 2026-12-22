<?php

namespace Tests\Feature;

use App\Enums\MovementType;
use App\Enums\ValueTag;
use App\Livewire\Masters\ItemForm;
use App\Livewire\Masters\Items;
use App\Livewire\Stock\InwardForm;
use App\Livewire\Stock\ItemDetails;
use App\Models\Category;
use App\Models\Item;
use App\Models\OpeningStock;
use App\Models\Uom;
use App\Models\User;
use App\Services\ItemPhoto;
use App\Services\StockLedger;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class ItemDetailsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Item $item;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-16 10:00');
        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
        $this->item = Item::create(['name' => 'Bearing', 'description' => '25 mm bore', 'category_id' => Category::create(['name' => 'Mech'])->id, 'uom_id' => Uom::create(['name' => 'Nos'])->id, 'min_stock' => 50]);
    }

    private function move(string $date, int $in, int $out): void
    {
        $source = OpeningStock::create(['transaction_date' => $date, 'created_by' => $this->admin->id]);
        DB::transaction(fn () => $in
            ? StockLedger::receive($this->item, MovementType::OpeningStock, $source, $date, (string) $in, (string) ($in * 10), $this->admin)
            : StockLedger::issue($this->item, MovementType::Outward, $source, $date, (string) $out, $this->admin));
    }

    public function test_it_lists_all_items_until_one_is_chosen_and_the_category_narrows_them(): void
    {
        $other = Category::create(['name' => 'Electrical']);
        Item::create(['name' => 'Fuse', 'category_id' => $other->id, 'uom_id' => $this->item->uom_id, 'min_stock' => 0]);

        Livewire::test(ItemDetails::class)->assertSee('Bearing')->assertSee('Fuse')
            ->set('category', (string) $other->id)->assertSee('Fuse')->assertDontSee('Bearing');
    }

    public function test_the_stock_card_has_one_row_per_movement_with_running_balances_for_the_range(): void
    {
        $this->move('2026-03-10', 40, 0); // before the financial year: only counts towards the opening
        $this->move('2026-04-05', 100, 0);
        $this->move('2026-04-12', 0, 60);
        $this->move('2026-04-12', 0, 48);

        $page = Livewire::test(ItemDetails::class)->set('item', (string) $this->item->id)->call('setRange', 'fy');
        $rows = $page->viewData('rows')->values();

        $this->assertSame([[80.0, 0.0, 48.0, 32.0], [140.0, 0.0, 60.0, 80.0], [40.0, 100.0, 0.0, 140.0]],
            $rows->map(fn ($r) => [$r['opening'], $r['in'], $r['out'], $r['closing']])->all());
        $page->assertSee('Below minimum')->assertSee('25 mm bore');

        $this->assertCount(1, $page->set('from', '2026-03-01')->set('to', '2026-03-31')->viewData('rows'));
    }

    public function test_graphs_read_posted_vouchers_by_month_and_by_year(): void
    {
        $dept = DB::table('departments')->insertGetId(['code' => 'DEP-1', 'name' => 'Extrusion']);
        $supplier = DB::table('suppliers')->insertGetId(['code' => 'SUP-1', 'name' => 'Acme', 'contact_person' => 'Ravi', 'phone' => '9000000000', 'address' => 'Kadapa']);
        foreach ([['posted', '2026-04-12', 30], ['posted', '2026-06-02', 20], ['draft', '2026-06-03', 999]] as [$status, $date, $qty]) {
            $v = DB::table('outward_vouchers')->insertGetId(['department_id' => $dept, 'transaction_date' => $date, 'requested_by' => 'Ravi', 'status' => $status, 'created_by' => $this->admin->id]);
            DB::table('outward_lines')->insert(['outward_voucher_id' => $v, 'department_id' => $dept, 'item_id' => $this->item->id, 'uom_id' => $this->item->uom_id, 'quantity' => $qty]);
        }
        $t = DB::table('inward_transactions')->insertGetId(['supplier_id' => $supplier, 'invoice_number' => 'A1', 'invoice_date' => '2026-05-01', 'transaction_date' => '2026-05-01', 'status' => 'posted', 'created_by' => $this->admin->id]);
        DB::table('inward_lines')->insert(['inward_transaction_id' => $t, 'item_id' => $this->item->id, 'uom_id' => $this->item->uom_id, 'quantity' => 4, 'line_total' => 500]);

        $page = Livewire::test(ItemDetails::class)->set('item', (string) $this->item->id)->call('setRange', 'fy');
        $month = $page->viewData('consumption');
        $this->assertSame('Apr 2026', $month['labels'][0]);
        $this->assertSame([30.0, 0.0, 20.0], array_slice($month['data'], 0, 3));
        $this->assertSame('Extrusion', $page->viewData('department')['datasets'][0]['label']);
        $this->assertSame(['labels' => ['May 2026'], 'data' => [125.0]], $page->viewData('price'));

        $this->assertSame(['labels' => ['FY 2026-27'], 'data' => [50.0]], $page->set('consumptionBy', 'year')->viewData('consumption'));
    }

    public function test_a_stores_operator_never_gets_the_purchase_rate(): void
    {
        $this->actingAs(User::factory()->create());
        $this->item->forceFill(['status' => 'approved'])->save();

        $page = Livewire::test(ItemDetails::class)->set('item', (string) $this->item->id);
        $this->assertNull($page->viewData('price'));
        $page->assertSee('Consumption over time')->assertDontSee('Purchase rate');
    }

    public function test_description_and_photo_are_saved_from_the_items_master_and_the_photo_is_private(): void
    {
        Storage::fake('local');

        Livewire::test(Items::class)->call('openEdit', $this->item->id)
            ->set('description', 'Deep groove')->set('value_tag', 'low')->set('photo', UploadedFile::fake()->image('bearing.png', 1600, 1200))
            ->call('save')->assertHasNoErrors();

        $item = $this->item->fresh();
        $this->assertSame('Deep groove', $item->description);
        Storage::disk('local')->assertExists($item->photo_path);
        $this->assertSame(800, getimagesizefromstring(Storage::disk('local')->get($item->photo_path))[0]);

        $url = ItemPhoto::url($item);
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');

        Livewire::test(Items::class)->call('openEdit', $item->id)->set('removePhoto', true)->call('save')->assertHasNoErrors();
        $this->assertNull($item->fresh()->photo_path);
        Storage::disk('local')->assertMissing($item->photo_path);

        auth()->logout();
        $this->get($url)->assertRedirect();
    }

    public function test_clearing_the_dropdowns_goes_back_to_the_list(): void
    {
        Livewire::test(ItemDetails::class)->set('item', (string) $this->item->id)
            ->set('item', null)->assertSet('item', '')->assertSee('1 item')
            ->set('supplier', null)->assertSet('supplier', '')->assertSee('1 item');

        Livewire::test(InwardForm::class)->set('supplier_id', null)->assertOk();
    }

    public function test_reset_shows_all_data_and_custom_takes_any_dates(): void
    {
        $this->move('2024-06-10', 40, 0);
        $this->move('2026-04-05', 100, 0);

        $page = Livewire::test(ItemDetails::class)->set('item', (string) $this->item->id);
        $this->assertCount(2, $page->viewData('rows')); // all data is the default
        $this->assertCount(1, $page->call('setRange', 'fy')->viewData('rows'));
        $this->assertCount(2, $page->call('setRange', 'all')->viewData('rows'));
        $this->assertSame('2024-06-10', $page->viewData('rangeFrom'));
        $this->assertCount(1, $page->call('setRange', 'custom')->set('to', '2025-01-01')->viewData('rows'));
    }

    public function test_suppliers_are_listed_filter_the_items_and_have_a_details_page(): void
    {
        $supplier = DB::table('suppliers')->insertGetId(['code' => 'SUP-1', 'name' => 'Acme Traders', 'contact_person' => 'Ravi', 'phone' => '9000000000', 'address' => 'Kadapa', 'status' => 'approved']);
        $t = DB::table('inward_transactions')->insertGetId(['supplier_id' => $supplier, 'invoice_number' => 'INV-77', 'invoice_date' => '2026-05-01', 'transaction_date' => '2026-05-01', 'status' => 'posted', 'created_by' => $this->admin->id]);
        DB::table('inward_lines')->insert(['inward_transaction_id' => $t, 'item_id' => $this->item->id, 'uom_id' => $this->item->uom_id, 'quantity' => 4, 'line_total' => 500]);
        Item::create(['name' => 'Fuse', 'category_id' => $this->item->category_id, 'uom_id' => $this->item->uom_id, 'min_stock' => 0]);

        Livewire::test(ItemDetails::class)->set('supplier', (string) $supplier)->assertSee('1 item');
        Livewire::test(ItemDetails::class)->set('item', (string) $this->item->id)->assertSee('Acme Traders')->assertSee('avg. rate')->assertSee('Current stock value');
        $url = route('sms.masters.suppliers.show', $supplier);
        $this->get($url)->assertOk()->assertSee('INV-77')->assertSee('Bearing')->assertSee('125.00');

        $this->actingAs(User::factory()->create());
        $this->item->forceFill(['status' => 'approved'])->save();
        Livewire::test(ItemDetails::class)->set('item', (string) $this->item->id)->assertSee('Acme Traders')->assertDontSee('avg. rate')->assertDontSee('Current stock value');
        $this->get($url)->assertOk()->assertSee('INV-77')->assertDontSee('125.00')->assertDontSee('500.00');
    }

    public function test_choosing_an_item_sets_its_category_and_narrows_the_suppliers(): void
    {
        $other = Category::create(['name' => 'Other']);
        $fuse = Item::create(['name' => 'Fuse', 'category_id' => $other->id, 'uom_id' => $this->item->uom_id, 'min_stock' => 0]);
        $acme = $this->receive($this->item, 'Acme Traders');
        $beta = $this->receive($fuse, 'Beta Supplies');

        $page = Livewire::test(ItemDetails::class);
        $this->assertCount(2, $page->viewData('supplierOptions'));

        $page->set('item', (string) $fuse->id)->assertSet('category', (string) $other->id);
        $this->assertSame(['Beta Supplies'], array_column($page->viewData('supplierOptions'), 'label'));

        // A supplier that never supplied the chosen item is dropped when the item changes.
        $page->set('supplier', (string) $beta)->set('item', (string) $this->item->id)->assertSet('supplier', '');
        $this->assertSame(['Acme Traders'], array_column($page->viewData('supplierOptions'), 'label'));

        // Choosing a supplier narrows the categories to what it supplied.
        $page->set('item', '')->set('category', '')->set('supplier', (string) $acme);
        $this->assertSame([$this->item->category_id], $page->viewData('categories')->pluck('id')->all());

        Livewire::withQueryParams(['item' => (string) $fuse->id])->test(ItemDetails::class)->assertSet('category', (string) $other->id);
    }

    public function test_the_popups_open_only_known_screens_and_the_page_follows_their_events(): void
    {
        $page = Livewire::test(ItemDetails::class)->set('item', (string) $this->item->id);

        $page->call('open', 'inward-form')->assertSet('showModal', true)->assertSet('modal', 'inward-form')->assertSeeLivewire('stock.inward-form');
        $page->call('open', 'outward-form')->assertSeeLivewire('stock.outward-form');
        $page->call('open', 'item-form', $this->item->id)->assertSeeLivewire('masters.item-form');
        $page->call('open', 'not-a-screen')->assertSet('modal', 'item-form');

        // A saved draft swaps the form for the voucher; closing and picking an item reset the pop-up.
        $dept = DB::table('departments')->insertGetId(['code' => 'DEP-1', 'name' => 'Extrusion']);
        $voucher = DB::table('outward_vouchers')->insertGetId(['department_id' => $dept, 'transaction_date' => '2026-05-01', 'requested_by' => 'Ravi', 'status' => 'draft', 'created_by' => $this->admin->id]);
        $supplier = $this->receive($this->item, 'Acme Traders');

        $page->dispatch('voucher-saved', kind: 'outward', id: $voucher)->assertSet('modal', 'outward-show')->assertSet('modalId', $voucher);
        $page->dispatch('modal-open', modal: 'supplier', id: $supplier, push: true)->assertSet('trail', [['outward-show', $voucher]])
            ->call('backModal')->assertSet('modal', 'outward-show');
        $page->dispatch('modal-close')->assertSet('showModal', false)->assertSet('trail', []);
        $page->dispatch('item-pick', id: $this->item->id)->assertSet('item', (string) $this->item->id);
    }

    public function test_the_item_form_popup_saves_through_the_same_rules_as_the_items_screen(): void
    {
        $page = Livewire::test(ItemForm::class, ['id' => $this->item->id])
            ->set('description', 'From the pop-up')->set('min_stock', '12')->set('value_tag', 'medium')->call('save')->assertHasNoErrors()
            ->assertDispatched('item-saved', id: $this->item->id, created: false);
        $this->assertSame('From the pop-up', $this->item->fresh()->description);

        Livewire::test(ItemForm::class)->set('name', '')->call('save')->assertHasErrors('name');
        Livewire::test(ItemForm::class)->set('name', 'Brand new')->set('category_id', (string) $this->item->category_id)
            ->set('uom_id', (string) $this->item->uom_id)->set('value_tag', 'low')->call('save')->assertHasNoErrors()->assertDispatched('item-saved', created: true);
        $this->assertTrue(Item::where('name', 'Brand new')->exists());
    }

    public function test_a_voucher_saved_in_the_popup_stays_on_the_page_and_the_form_prefills_the_item(): void
    {
        $form = Livewire::test(InwardForm::class, ['embedded' => true, 'item' => $this->item->id]);
        $this->assertSame((string) $this->item->id, $form->get('lines.0.item_id'));
        $supplier = DB::table('suppliers')->insertGetId(['code' => 'SUP-9', 'name' => 'Pop Supplier', 'contact_person' => 'Ravi', 'phone' => '9000000000', 'address' => 'Kadapa', 'status' => 'approved', 'is_active' => true]);

        $form->set('supplier_id', (string) $supplier)->set('invoice_number', 'POP-1')->set('lines.0.quantity', '3')->set('lines.0.line_total', '90')
            ->call('save')->assertHasNoErrors()->assertDispatched('voucher-saved', kind: 'inward')->assertNoRedirect();
    }

    private function receive(Item $item, string $supplierName): int
    {
        $supplier = DB::table('suppliers')->insertGetId(['code' => 'S-'.$supplierName, 'name' => $supplierName, 'contact_person' => 'Ravi', 'phone' => '9000000000', 'address' => 'Kadapa', 'status' => 'approved']);
        $t = DB::table('inward_transactions')->insertGetId(['supplier_id' => $supplier, 'invoice_number' => 'I-'.$supplierName, 'invoice_date' => '2026-05-01', 'transaction_date' => '2026-05-01', 'status' => 'posted', 'created_by' => $this->admin->id]);
        DB::table('inward_lines')->insert(['inward_transaction_id' => $t, 'item_id' => $item->id, 'uom_id' => $item->uom_id, 'quantity' => 4, 'line_total' => 400]);

        return $supplier;
    }

    public function test_with_an_item_open_only_the_item_picker_shows_and_it_offers_every_item(): void
    {
        $other = Category::create(['name' => 'Other']);
        Item::create(['name' => 'Fuse', 'category_id' => $other->id, 'uom_id' => $this->item->uom_id, 'min_stock' => 0]);

        $page = Livewire::test(ItemDetails::class)->assertSee('All categories')->assertSee('All suppliers');
        $page->set('item', (string) $this->item->id)->assertDontSee('All categories')->assertDontSee('All suppliers');
        $this->assertCount(2, $page->viewData('itemOptions'));
    }

    public function test_clearing_the_item_returns_to_the_plain_list_with_no_category_left_over(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(ItemDetails::class)
            ->set('item', (string) $this->item->id)
            ->assertSet('category', (string) $this->item->category_id)
            ->set('item', null)
            ->assertSet('item', '')
            ->assertSet('category', '')
            ->assertSet('supplier', '');
    }

    public function test_all_data_is_the_default_range_and_this_financial_year_is_a_choice(): void
    {
        $this->actingAs($this->admin);

        $page = Livewire::test(ItemDetails::class, ['item' => (string) $this->item->id]);
        $this->assertSame('all', $page->viewData('mode'));

        $page->call('setRange', 'fy');
        $this->assertSame('fy', $page->viewData('mode'));

        $page->call('setRange', 'all');
        $this->assertSame('all', $page->viewData('mode'));
        $page->assertSet('range', '');
    }

    private function sheetOf(mixed $page): array
    {
        $path = tempnam(sys_get_temp_dir(), 'x').'.xlsx';
        file_put_contents($path, base64_decode($page->effects['download']['content']));
        $rows = array_slice(IOFactory::load($path)->getActiveSheet()->toArray(null, true, false), 3);
        @unlink($path);

        return $rows;
    }

    public function test_the_list_filters_to_items_at_or_below_minimum_stock_and_exports_the_same_rows(): void
    {
        $this->move('2026-04-05', 20, 0); // Bearing: 20 in stock, minimum 50 -> low
        Item::create(['name' => 'Fuse', 'category_id' => $this->item->category_id, 'uom_id' => $this->item->uom_id, 'min_stock' => 0]);

        $page = Livewire::test(ItemDetails::class)->assertSee('Bearing')->assertSee('Fuse')->assertSee('Price per item')->assertSee('Min stock')
            ->set('low', true)->assertSee('Bearing')->assertDontSee('Fuse');

        $page->call('exportExcel', 'filtered')->assertFileDownloaded();
        $rows = $this->sheetOf($page);

        $this->assertSame(['Sl. No', 'Item name', 'Item code', 'Category', 'Price per item', 'UOM', 'Qty', 'Value', 'Min stock', 'Value tag'], $rows[0]);
        $this->assertCount(2, $rows); // header + Bearing only
        $this->assertSame([1, 'Bearing'], [(int) $rows[1][0], $rows[1][1]]);
        $this->assertEquals([20, 50], [$rows[1][6], $rows[1][8]]);
    }

    public function test_an_operator_sees_and_exports_the_list_without_price_or_value(): void
    {
        $this->item->forceFill(['status' => 'approved'])->save();
        $this->actingAs(User::factory()->create());

        $page = Livewire::test(ItemDetails::class)->assertSee('Bearing')->assertSee('Min stock')->assertDontSee('Price per item')->assertDontSee('₹');
        $page->call('exportExcel', 'all')->assertFileDownloaded();

        $this->assertSame(['Sl. No', 'Item name', 'Item code', 'Category', 'UOM', 'Qty', 'Min stock', 'Value tag'], $this->sheetOf($page)[0]);
    }

    public function test_every_item_carries_a_value_tag_that_is_required_shown_in_the_list_and_on_the_card(): void
    {
        $form = Livewire::test(ItemForm::class)
            ->set('name', 'Gasket')->set('category_id', (string) $this->item->category_id)->set('uom_id', (string) $this->item->uom_id)->set('min_stock', '5');
        $form->call('save')->assertHasErrors(['value_tag' => 'required']);
        $form->set('value_tag', 'urgent')->call('save')->assertHasErrors(['value_tag']);
        $form->set('value_tag', 'high')->call('save')->assertHasNoErrors();

        $gasket = Item::where('name', 'Gasket')->first();
        $this->assertSame(ValueTag::High, $gasket->value_tag);

        Livewire::test(ItemDetails::class)->assertSee('High value')->assertSee('Value tag')
            ->set('item', (string) $gasket->id)->assertSee('High value');
    }
}
