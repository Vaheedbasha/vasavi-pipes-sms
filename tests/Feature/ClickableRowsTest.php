<?php

namespace Tests\Feature;

use App\Enums\ApprovalStatus;
use App\Livewire\Admin\Users;
use App\Livewire\Masters\Categories;
use App\Livewire\Masters\Items;
use App\Livewire\Masters\Uoms;
use App\Models\Category;
use App\Models\Item;
use App\Models\Uom;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Lists have no Actions column: a row opens a pop-up that holds the record's actions. */
class ClickableRowsTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_master_row_opens_a_pop_up_with_the_actions_the_user_is_allowed(): void
    {
        $admin = User::factory()->admin()->create();
        $uom = Uom::create(['name' => 'Box']);

        Livewire::actingAs($admin)->test(Uoms::class)
            ->assertDontSee('>Actions<', false)
            ->call('openView', $uom->id)
            ->assertSet('viewOpen', true)
            ->assertSee('Deactivate')
            ->call('openEdit', $uom->id)
            ->assertSet('viewOpen', false)
            ->assertSet('formOpen', true);
    }

    public function test_pending_records_keep_a_quick_approve_for_admins_but_not_for_operators(): void
    {
        $category = Category::create(['name' => 'Waiting']);
        $category->forceFill(['status' => ApprovalStatus::PendingApproval])->save();

        Livewire::actingAs(User::factory()->admin()->create())->test(Categories::class)
            ->assertSee('askApprove', false);
        Livewire::actingAs(User::factory()->create())->test(Categories::class)
            ->assertDontSee('askApprove', false);
    }

    public function test_the_item_pop_up_never_shows_money_to_an_operator(): void
    {
        $category = Category::create(['name' => 'Bearings']);
        $category->forceFill(['status' => ApprovalStatus::Approved])->save();
        $item = Item::create(['name' => 'Bearing', 'category_id' => $category->id, 'uom_id' => Uom::create(['name' => 'Nos'])->id, 'min_stock' => 5]);
        $item->forceFill(['status' => ApprovalStatus::Approved])->save();

        Livewire::actingAs(User::factory()->create())->test(Items::class)
            ->call('openView', $item->id)
            ->assertSee('Minimum stock')
            ->assertDontSee('Stock value')
            ->assertDontSee('Average cost');
    }

    public function test_the_user_pop_up_is_admin_only_and_offers_the_account_actions(): void
    {
        $admin = User::factory()->admin()->create();
        $other = User::factory()->create();

        Livewire::actingAs($admin)->test(Users::class)
            ->call('openView', $other->id)
            ->assertSee('Reset password')
            ->assertSee('Change role');

        Livewire::actingAs($other)->test(Users::class)->assertForbidden();
    }
}
