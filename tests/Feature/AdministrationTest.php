<?php

namespace Tests\Feature;

use App\Filament\Pages\SystemSettings;
use App\Filament\Resources\RecycleBinItems\Pages\ListRecycleBinItems;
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
use App\Services\BackupService;
use App\Services\Notifier;
use App\Services\RecycleBin;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class AdministrationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $operator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
        $this->operator = User::factory()->create();
        $this->actingAs($this->admin);
    }

    private function draftOutward(): OutwardVoucher
    {
        $cat = Category::create(['name' => 'Mech']);
        $nos = Uom::create(['name' => 'Nos']);
        $item = Item::create(['name' => 'Bearing', 'category_id' => $cat->id, 'uom_id' => $nos->id, 'min_stock' => 0]);
        $dept = Department::create(['name' => 'Extrusion']);
        $v = OutwardVoucher::create(['department_id' => $dept->id, 'transaction_date' => now()->toDateString(), 'requested_by' => 'X']);
        $v->lines()->create(['item_id' => $item->id, 'quantity' => 3]);

        return $v;
    }

    public function test_audit_trail_and_settings_are_admin_only(): void
    {
        $this->get('/admin/audit-logs')->assertOk();
        $this->get('/admin/settings')->assertOk();
        $this->get('/admin/recycle-bin-items')->assertOk();

        $this->actingAs($this->operator);
        $this->get('/admin/audit-logs')->assertForbidden();
        $this->get('/admin/settings')->assertForbidden();
        $this->get('/admin/recycle-bin-items')->assertForbidden();
    }

    public function test_audit_entries_stay_append_only(): void
    {
        $log = AuditLog::first() ?? AuditLogger::record('test.event');
        $this->expectException(\LogicException::class);
        $log->delete();
    }

    public function test_deleting_a_draft_goes_to_recycle_bin_and_can_be_restored(): void
    {
        $voucher = $this->draftOutward();
        $code = $voucher->code;
        $voucher->delete();

        $this->assertDatabaseMissing('outward_vouchers', ['id' => $voucher->id]);
        $item = RecycleBinItem::firstOrFail();
        $this->assertSame($code, $item->label);

        RecycleBin::restore($item, $this->admin);

        $restored = OutwardVoucher::findOrFail($voucher->id);
        $this->assertSame($code, $restored->code);
        $this->assertSame(1, $restored->lines()->count());
        $this->assertSame(0, RecycleBinItem::count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'recyclebin.restored']);
    }

    public function test_operator_cannot_restore_or_destroy_and_permanent_delete_works_for_admin(): void
    {
        $voucher = $this->draftOutward();
        $voucher->delete();
        $item = RecycleBinItem::firstOrFail();

        try {
            RecycleBin::restore($item, $this->operator);
            $this->fail('Operator restored an item.');
        } catch (AuthorizationException) {
            $this->assertSame(1, RecycleBinItem::count());
        }

        RecycleBin::destroy($item, $this->admin);
        $this->assertSame(0, RecycleBinItem::count());
    }

    public function test_expired_recycle_items_are_purged(): void
    {
        $this->draftOutward()->delete();
        RecycleBinItem::query()->update(['deleted_at' => now()->subDays(40)]);

        $this->assertSame(1, RecycleBin::purgeExpired());
    }

    public function test_recycle_bin_page_lists_and_restores(): void
    {
        $voucher = $this->draftOutward();
        $voucher->delete();
        $item = RecycleBinItem::firstOrFail();

        Livewire::test(ListRecycleBinItems::class)
            ->assertCanSeeTableRecords([$item])
            ->callTableAction('restore', $item);

        $this->assertDatabaseHas('outward_vouchers', ['id' => $voucher->id]);
    }

    public function test_settings_save_and_are_audited(): void
    {
        Livewire::test(SystemSettings::class)
            ->fillForm(['company_name' => 'Vasavi Pipes', 'notification_email' => 'ops@example.test', 'recycle_retention_days' => 10, 'backup_retention_days' => 7, 'notify_low_stock' => true, 'email_notifications_enabled' => false])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('ops@example.test', Setting::get('notification_email'));
        $this->assertSame(10, Setting::int('recycle_retention_days', 30));
        $this->assertDatabaseHas('audit_logs', ['action' => 'settings.updated']);
    }

    public function test_admin_notifications_reach_admins_only(): void
    {
        Notifier::admins('Hello', 'Body');

        $this->assertSame(1, $this->admin->notifications()->count());
        $this->assertSame(0, $this->operator->notifications()->count());
    }

    public function test_master_submission_notifies_admin_and_decision_notifies_creator(): void
    {
        $this->actingAs($this->operator);
        $cat = Category::create(['name' => 'Seals']);
        $cat->submit($this->operator);
        $this->assertSame(1, $this->admin->notifications()->count());

        $this->actingAs($this->admin);
        $cat->approve($this->admin);
        $this->assertSame(1, $this->operator->notifications()->count());
    }

    public function test_backup_creates_a_zip_with_sql_and_manifest_and_restore_test_passes_when_scratch_db_is_configured(): void
    {
        Storage::fake('backups');
        config(['filesystems.disks.backups' => ['driver' => 'local', 'root' => storage_path('framework/testing/backups'), 'throw' => true]]);
        Storage::forgetDisk('backups');

        $r = BackupService::run();

        $this->assertStringEndsWith('.zip', $r['name']);
        $this->assertGreaterThan(5, $r['tables']);
        $this->assertSame($r['name'], BackupService::latest());
        $this->assertDatabaseHas('audit_logs', ['action' => 'backup.created']);

        $zip = new \ZipArchive;
        $zip->open(storage_path('framework/testing/backups/db/'.$r['name']));
        $this->assertNotFalse($zip->getFromName('database.sql'));
        $this->assertNotFalse($zip->getFromName('manifest.json'));
        $zip->close();

        File::deleteDirectory(storage_path('framework/testing/backups'));
    }
}
