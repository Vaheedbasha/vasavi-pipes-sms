<?php

namespace Tests\Feature\Admin;

use App\Livewire\Admin\AuditTrail;
use App\Livewire\Admin\RecycleBinPage;
use App\Livewire\Admin\Settings;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Department;
use App\Models\Item;
use App\Models\OutwardVoucher;
use App\Models\RecycleBinItem;
use App\Models\Setting;
use App\Models\Uom;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\DemoDataManager;
use Database\Seeders\UomSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class AdminScreensTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $operator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create(['name' => 'Asha Admin']);
        $this->operator = User::factory()->create();
        $this->actingAs($this->admin);
    }

    private function draftOutward(): OutwardVoucher
    {
        $item = Item::create(['name' => 'Bearing', 'category_id' => Category::create(['name' => 'Mech'])->id, 'uom_id' => Uom::create(['name' => 'Nos'])->id, 'min_stock' => 0]);
        $v = OutwardVoucher::create(['department_id' => Department::create(['name' => 'Extrusion'])->id, 'transaction_date' => now()->toDateString(), 'requested_by' => 'X']);
        $v->lines()->create(['item_id' => $item->id, 'quantity' => 3]);

        return $v;
    }

    public function test_every_administration_screen_is_admin_only(): void
    {
        foreach (['sms.admin.audit', 'sms.admin.recycle', 'sms.admin.settings'] as $route) {
            $this->actingAs($this->admin)->get(route($route))->assertOk();
            $this->actingAs($this->operator)->get(route($route))->assertForbidden();
        }

        foreach ([AuditTrail::class, RecycleBinPage::class, Settings::class] as $component) {
            Livewire::actingAs($this->operator)->test($component)->assertForbidden();
        }
    }

    public function test_audit_trail_lists_filters_searches_and_shows_detail(): void
    {
        AuditLogger::record('outward.posted', null, after: ['code' => 'OUT-1']);
        AuditLogger::record('user.disabled', null, before: ['is_active' => true], after: ['is_active' => false]);

        $shown = fn ($c) => $c->viewData('rows')->pluck('action')->all();

        $c = Livewire::test(AuditTrail::class);
        $this->assertEqualsCanonicalizing(['outward.posted', 'user.disabled'], $shown($c));

        $c->set('filters.action', 'outward.posted');
        $this->assertSame(['outward.posted'], $shown($c));

        $c->call('clearFilters')->set('search', 'disabled');
        $this->assertSame(['user.disabled'], $shown($c));

        $c->set('search', '')->set('filters.from', now()->addDay()->toDateString())->assertSee('No matches');

        $id = AuditLog::where('action', 'user.disabled')->value('id');
        $c->call('clearFilters')->call('showDetail', $id)->assertSet('detailOpen', true)->assertSee('is_active');
    }

    public function test_audit_entries_cannot_be_changed_from_the_screen(): void
    {
        $component = Livewire::test(AuditTrail::class);

        $this->assertFalse(method_exists($component->instance(), 'delete'));
        $this->assertFalse(method_exists($component->instance(), 'update'));
    }

    public function test_recycle_bin_restores_a_draft_and_permanently_deletes_another(): void
    {
        $first = $this->draftOutward();
        $code = $first->code;
        $first->delete();
        $item = RecycleBinItem::firstOrFail();

        Livewire::test(RecycleBinPage::class)->assertSee($code)->call('restore', $item->id);
        $this->assertDatabaseHas('outward_vouchers', ['id' => $first->id, 'code' => $code]);
        $this->assertSame(0, RecycleBinItem::count());

        OutwardVoucher::where('code', $code)->firstOrFail()->delete();
        $again = RecycleBinItem::firstOrFail();
        Livewire::test(RecycleBinPage::class)->call('destroy', $again->id);
        $this->assertSame(0, RecycleBinItem::count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'recyclebin.permanently_deleted']);
    }

    public function test_recycle_bin_empty_state_and_search(): void
    {
        Livewire::test(RecycleBinPage::class)->assertSee('The Recycle Bin is empty');

        $this->draftOutward()->delete();
        Livewire::test(RecycleBinPage::class)->set('search', 'ZZZ')->assertSee('No matches');
    }

    public function test_settings_load_validate_and_save_with_an_audit_entry(): void
    {
        Setting::put('company_name', 'Vasavi Pipes Private Limited');

        Livewire::test(Settings::class)
            ->assertSet('company_name', 'Vasavi Pipes Private Limited')
            ->set('company_name', '')->set('recycle_retention_days', 0)->set('notification_email', 'not-an-email')->call('save')
            ->assertHasErrors(['company_name', 'recycle_retention_days', 'notification_email'])
            ->set('company_name', ' Vasavi Pipes ')->set('recycle_retention_days', 10)->set('backup_retention_days', 7)
            ->set('notification_email', 'ops@example.test')->set('notify_low_stock', true)->set('fy_start_month', 1)
            ->call('save')->assertHasNoErrors();

        $this->assertSame('Vasavi Pipes', Setting::get('company_name'));
        $this->assertSame(10, Setting::int('recycle_retention_days', 30));
        $this->assertSame('1', Setting::get('notify_low_stock'));
        $this->assertSame(1, Setting::int('fy_start_month', 4));
        $this->assertDatabaseHas('audit_logs', ['action' => 'settings.updated']);
    }

    public function test_test_email_needs_an_address_then_reports_what_the_mailer_did(): void
    {
        config(['mail.default' => 'array']);
        $transport = fn () => app('mail.manager')->mailer('array')->getSymfonyTransport();

        Livewire::test(Settings::class)->call('sendTestEmail');
        $this->assertCount(0, $transport()->messages(), 'no address saved, nothing sent');

        Setting::put('notification_email', 'ops@example.test');
        Livewire::test(Settings::class)->call('sendTestEmail');

        $this->assertCount(1, $transport()->messages());
        $this->assertStringContainsString('[Vasavi SMS] Test email', $transport()->messages()[0]->getOriginalMessage()->getSubject());
        $this->assertDatabaseHas('audit_logs', ['action' => 'settings.test_email_sent']);
    }

    public function test_test_email_is_admin_only(): void
    {
        config(['mail.default' => 'array']);

        Livewire::actingAs(User::factory()->create())->test(Settings::class)->assertForbidden();
        $this->assertCount(0, app('mail.manager')->mailer('array')->getSymfonyTransport()->messages());
    }

    public function test_demo_data_can_be_loaded_then_deleted_with_the_typed_confirmation(): void
    {
        Storage::fake('local');
        $this->seed(UomSeeder::class);

        Livewire::test(Settings::class)->call('openDemoLoad')->call('loadDemo');
        $this->assertGreaterThan(10, Item::count());

        Livewire::test(Settings::class)
            ->call('openDemoDelete')->set('confirmText', 'wrong')->call('deleteDemo')->assertHasErrors('confirmText');
        $this->assertGreaterThan(10, Item::count(), 'a wrong confirmation deletes nothing');

        Livewire::test(Settings::class)->call('openDemoDelete')->set('confirmText', 'DELETE DEMO DATA')->call('deleteDemo')->assertHasNoErrors();
        $this->assertSame(0, Item::count());
        $this->assertTrue(DemoDataManager::canLoad());
    }

    public function test_settings_page_blocks_demo_delete_after_real_data(): void
    {
        $this->seed(UomSeeder::class);
        Storage::fake('local');
        DemoDataManager::load($this->admin, false);
        $this->travel(5)->minutes();
        Category::query()->create(['name' => 'Real category', 'status' => 'approved']);

        Livewire::test(Settings::class)->call('openDemoDelete')->set('confirmText', 'DELETE DEMO DATA')->call('deleteDemo');

        $this->assertGreaterThan(10, Item::count());
    }

    public function test_several_notification_addresses_are_checked_and_saved_as_a_tidy_list(): void
    {
        Livewire::test(Settings::class)
            ->set('notification_email', 'ops@example.test, not-valid')->call('save')->assertHasErrors(['notification_email'])
            ->set('notification_email', "ops@example.test;  owner@example.test\nops@example.test")->call('save')->assertHasNoErrors()->assertSet('notification_email', 'ops@example.test, owner@example.test');

        $this->assertSame('ops@example.test, owner@example.test', Setting::get('notification_email'));
        $this->assertSame(['ops@example.test', 'owner@example.test'], Setting::notificationEmails());
    }
}
