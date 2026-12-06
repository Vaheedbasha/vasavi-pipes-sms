<?php

namespace Tests\Feature;

use App\Enums\ApprovalStatus;
use App\Filament\Resources\Items\Pages\ManageItems;
use App\Models\Category;
use App\Models\Item;
use App\Models\Uom;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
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

    public function test_admin_creates_approved_item_with_generated_code(): void
    {
        Livewire::test(ManageItems::class)->callAction('create', $this->data())->assertHasNoActionErrors();

        $item = Item::firstWhere('name', 'Air hose 8mm');
        $this->assertMatchesRegularExpression('/^ITM-\d{4}$/', $item->code);
        $this->assertSame(ApprovalStatus::Approved, $item->status);
        $this->assertSame('5.000', $item->min_stock);
    }

    public function test_item_requires_approved_active_category_and_uom(): void
    {
        $operator = User::factory()->create();
        $draftCategory = $this->actingAsOperatorAndMake($operator, fn () => Category::create(['name' => 'Draft cat']));
        $inactiveUom = Uom::create(['name' => 'Old']);
        $inactiveUom->forceFill(['is_active' => false])->save();

        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(ManageItems::class)
            ->callAction('create', $this->data(['category_id' => $draftCategory->id]))
            ->assertHasActionErrors(['category_id']);
        Livewire::test(ManageItems::class)
            ->callAction('create', $this->data(['uom_id' => $inactiveUom->id]))
            ->assertHasActionErrors(['uom_id']);
        $this->assertSame(0, Item::count());
    }

    private function actingAsOperatorAndMake(User $operator, callable $make): mixed
    {
        $this->actingAs($operator);

        return $make();
    }

    public function test_duplicate_name_in_same_category_is_blocked_but_allowed_in_another(): void
    {
        Item::create($this->data());
        $other = Category::create(['name' => 'Hydraulic']);

        Livewire::test(ManageItems::class)
            ->callAction('create', $this->data(['name' => 'air hose 8MM']))
            ->assertHasActionErrors(['name']);

        Livewire::test(ManageItems::class)
            ->callAction('create', $this->data(['category_id' => $other->id]))
            ->assertHasNoActionErrors();

        $this->expectException(QueryException::class);
        Item::create($this->data(['name' => 'Air hose 8mm']));
    }

    public function test_operator_item_is_draft_then_needs_admin_approval(): void
    {
        $operator = User::factory()->create();
        $this->actingAs($operator);

        Livewire::test(ManageItems::class)->callAction('create', $this->data(['status' => 'approved']))->assertHasNoActionErrors();
        $item = Item::first();
        $this->assertSame(ApprovalStatus::Draft, $item->status);
        $this->assertSame(0, Item::selectable()->count());

        Livewire::test(ManageItems::class)->callTableAction('submit', $item);
        Livewire::test(ManageItems::class)->assertTableActionHidden('approve', $item);

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        Livewire::test(ManageItems::class)->callTableAction('reject', $item, ['reason' => 'Wrong category']);
        $this->assertSame('Wrong category', $item->fresh()->rejection_reason);
        $this->assertSame(0, Item::selectable()->count());
    }

    public function test_negative_minimum_stock_is_rejected(): void
    {
        Livewire::test(ManageItems::class)
            ->callAction('create', $this->data(['min_stock' => -1]))
            ->assertHasActionErrors(['min_stock']);

        $this->expectException(QueryException::class);
        \DB::table('items')->insert([
            'name' => 'Raw', 'category_id' => $this->category->id, 'uom_id' => $this->uom->id,
            'min_stock' => -5, 'status' => 'draft', 'created_at' => now(), 'updated_at' => now(),
        ]);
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
