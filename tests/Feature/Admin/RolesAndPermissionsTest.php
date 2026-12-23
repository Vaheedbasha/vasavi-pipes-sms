<?php

namespace Tests\Feature\Admin;

use App\Enums\ApprovalStatus;
use App\Enums\VoucherStatus;
use App\Livewire\Admin\Roles;
use App\Livewire\Admin\Users;
use App\Livewire\Home;
use App\Livewire\Masters\Items;
use App\Livewire\Stock\InwardIndex;
use App\Models\AccessRole;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\InwardTransaction;
use App\Models\Item;
use App\Models\Uom;
use App\Models\User;
use App\Support\Navigation;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Admin-made roles: what each permission opens, what money visibility means, and what stays Admin-only. */
class RolesAndPermissionsTest extends TestCase
{
    use RefreshDatabase;

    private function userWith(array $permissions, string $name = 'Custom'): User
    {
        $role = AccessRole::create(['name' => $name, 'slug' => strtolower($name), 'is_system' => false]);
        $role->syncPermissions($permissions);
        $user = User::factory()->create();
        $user->assignAccessRole($role);

        return $user->fresh();
    }

    public function test_the_built_in_roles_exist_and_a_user_without_a_role_falls_back_to_the_matching_one(): void
    {
        $this->assertSame(['Admin', 'Stores Operator'], AccessRole::query()->orderBy('id')->pluck('name')->all());

        $operator = User::factory()->create(); // no access_role_id
        $this->assertSame('Stores Operator', $operator->roleName());
        $this->assertTrue($operator->hasPermission('inward.post'));
        $this->assertFalse($operator->hasPermission('inward.reverse'));
        $this->assertFalse($operator->canSeeMoney());

        $admin = User::factory()->admin()->create();
        $this->assertTrue($admin->hasPermission('anything.at.all') || $admin->hasPermission('inward.reverse'));
        $this->assertTrue($admin->canSeeMoney());
    }

    public function test_a_custom_role_opens_only_what_it_was_given(): void
    {
        $user = $this->userWith(['inward.view', 'reports.view']);

        $this->actingAs($user)->get(route('sms.stock.inward'))->assertOk();
        $this->get(route('sms.stock.outward'))->assertForbidden();
        $this->get(route('sms.masters.departments'))->assertForbidden();
        $this->get(route('sms.admin.users'))->assertForbidden();
        $this->get(route('sms.admin.roles'))->assertForbidden();
        $this->get(route('sms.reports.stock'))->assertOk();

        $this->assertFalse($user->can('create', InwardTransaction::class));
        $labels = collect(Navigation::flat($user))->pluck('label')->all();
        $this->assertContains('Inward', $labels);
        $this->assertNotContains('Outward', $labels);
        $this->assertNotContains('Users', $labels);
    }

    public function test_export_post_and_reverse_are_separate_permissions(): void
    {
        $viewer = $this->userWith(['inward.view'], 'Viewer');
        Livewire::actingAs($viewer)->test(InwardIndex::class)->call('exportExcel', 'all')->assertForbidden();

        $exporter = $this->userWith(['inward.view', 'inward.export'], 'Exporter');
        Livewire::actingAs($exporter)->test(InwardIndex::class)->call('exportExcel', 'all')->assertFileDownloaded();

        $poster = $this->userWith(['inward.post'], 'Poster'); // post alone still needs and gets view
        $this->assertFalse($poster->can('reverse', new InwardTransaction(['status' => VoucherStatus::Posted])));
    }

    public function test_money_is_its_own_permission(): void
    {
        $without = $this->userWith(['inward.view'], 'NoMoney');
        $with = $this->userWith(['inward.view', 'money.view'], 'WithMoney');

        $this->assertFalse(Livewire::actingAs($without)->test(InwardIndex::class)->viewData('admin'));
        $this->assertTrue(Livewire::actingAs($with)->test(InwardIndex::class)->viewData('admin'));
        $this->assertFalse($without->canSeeMoney());
        $this->assertTrue($with->canSeeMoney());
    }

    public function test_a_role_that_can_approve_sees_and_decides_pending_records_but_others_cannot(): void
    {
        $maker = $this->userWith(['items.view', 'items.create'], 'Maker');
        $checker = $this->userWith(['items.view', 'items.approve'], 'Checker');
        $item = $this->actingAs($maker)->itemFor($maker);

        $this->assertTrue($checker->can('approve', $item));
        $this->assertFalse($maker->can('approve', $item));
        $this->assertTrue(Item::query()->visibleTo($checker)->whereKey($item->id)->exists());

        $item->approve($checker);
        $this->assertSame(ApprovalStatus::Approved, $item->fresh()->status);
    }

    private function itemFor(User $maker): Item
    {
        $item = Item::create(['name' => 'Gasket', 'category_id' => Category::create(['name' => 'Mech'])->id, 'uom_id' => Uom::create(['name' => 'Nos'])->id, 'min_stock' => 1, 'value_tag' => 'low']);
        $item->forceFill(['status' => ApprovalStatus::PendingApproval])->save();

        return $item;
    }

    public function test_a_role_with_no_dashboard_lands_on_its_first_allowed_screen(): void
    {
        $user = $this->userWith(['outward.view'], 'OutwardOnly');

        Livewire::actingAs($user)->test(Home::class)->assertRedirect(route('sms.stock.outward'));
        $this->actingAs($this->userWith(['dashboard.view'], 'DashOnly'))->get(route('sms.home'))->assertOk();
    }

    public function test_admin_creates_edits_and_deletes_roles_and_view_is_added_for_any_action(): void
    {
        $admin = User::factory()->admin()->create();

        $page = Livewire::actingAs($admin)->test(Roles::class)->call('openCreate')
            ->set('name', 'Receiving clerk')->set('perms', ['bogus.key'])->call('save')->assertHasErrors(['perms.0'])
            ->set('perms', ['inward.post', 'money.view'])->call('save')->assertHasNoErrors();

        $role = AccessRole::where('name', 'Receiving clerk')->firstOrFail();
        $this->assertEqualsCanonicalizing(['inward.post', 'inward.view', 'money.view'], $role->permissionKeys());
        $this->assertTrue(AuditLog::where('action', 'role.created')->exists());

        $page->call('openCreate')->set('name', 'receiving clerk')->call('save')->assertHasErrors(['name']);

        $page->call('openEdit', $role->id)->set('perms', ['inward.view'])->call('save');
        $this->assertSame(['inward.view'], $role->fresh()->permissionKeys());

        $holder = User::factory()->create();
        $holder->assignAccessRole($role);
        $page->call('askDelete', $role->id);
        $this->assertDatabaseHas('access_roles', ['id' => $role->id]); // a user still holds it

        $holder->assignAccessRole(AccessRole::operator());
        $page->call('delete', $role->id);
        $this->assertDatabaseMissing('access_roles', ['id' => $role->id]);
    }

    public function test_the_admin_role_is_locked_and_built_in_roles_cannot_be_deleted(): void
    {
        $admin = User::factory()->admin()->create();

        Livewire::actingAs($admin)->test(Roles::class)->call('openEdit', AccessRole::admin()->id)->set('perms', [])->call('save')->assertHasErrors(['name']);
        $this->assertSame(Permissions::all(), AccessRole::admin()->permissionKeys());

        Livewire::actingAs($admin)->test(Roles::class)->call('delete', AccessRole::operator()->id);
        $this->assertDatabaseHas('access_roles', ['slug' => 'stores_operator']);

        Livewire::actingAs($admin)->test(Roles::class)->call('openEdit', AccessRole::operator()->id)
            ->set('perms', ['dashboard.view'])->call('save')->assertHasNoErrors();
        $this->assertSame(['dashboard.view'], AccessRole::operator()->permissionKeys());
    }

    public function test_only_an_admin_manages_roles(): void
    {
        $operator = User::factory()->create();
        Livewire::actingAs($operator)->test(Roles::class)->assertForbidden();
    }

    public function test_the_users_screen_assigns_a_custom_role_and_that_user_is_never_an_admin(): void
    {
        $admin = User::factory()->admin()->create();
        $role = AccessRole::create(['name' => 'Auditor', 'slug' => 'auditor', 'is_system' => false]);
        $target = User::factory()->create();

        Livewire::actingAs($admin)->test(Users::class)->call('openRole', $target->id)->set('newRole', (string) $role->id)->call('saveRole')->assertHasNoErrors();

        $target->refresh();
        $this->assertSame('Auditor', $target->roleName());
        $this->assertFalse($target->isAdmin());
        $this->assertSame('Auditor', AuditLog::where('action', 'user.role_changed')->latest('id')->first()->after['role']);

        Livewire::actingAs($admin)->test(Users::class)->set('name', 'New Person')->set('email', 'new@example.test')->set('role', (string) $role->id)->call('create')->assertHasNoErrors();
        $this->assertSame('Auditor', User::where('email', 'new@example.test')->first()->roleName());
    }

    public function test_items_screen_follows_the_role(): void
    {
        $viewer = $this->userWith(['items.view'], 'ItemViewer');
        Livewire::actingAs($viewer)->test(Items::class)->assertOk();
        $this->assertFalse($viewer->can('create', Item::class));
    }
}
