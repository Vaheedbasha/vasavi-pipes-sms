<?php

namespace Tests\Feature;

use App\Filament\Pages\SystemSettings;
use App\Models\Category;
use App\Models\Item;
use App\Models\OutwardAttachment;
use App\Models\Setting;
use App\Models\Uom;
use App\Models\User;
use App\Services\DemoDataManager;
use Database\Seeders\UomSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class DemoDataManagerTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $this->seed(UomSeeder::class);
        Storage::fake('local');

        return User::factory()->admin()->create();
    }

    public function test_load_then_wipe_returns_an_empty_system_and_keeps_users_uoms_and_settings(): void
    {
        $admin = $this->admin();
        $this->assertFalse(app()->environment('local')); // the manager, not the environment, allows the run

        $this->assertTrue(DemoDataManager::canLoad());
        $result = DemoDataManager::load($admin, false);

        $this->assertNotEmpty($result['operator_password']);
        $this->assertGreaterThan(10, Item::count());
        $this->assertTrue(DB::table('stock_movements')->exists());
        $this->assertNotNull(User::where('email', DemoDataManager::OPERATOR_EMAIL)->first());
        $this->assertTrue(DemoDataManager::canWipe());
        $this->assertDatabaseHas('audit_logs', ['action' => 'demo_data.loaded']);
        $attachmentPaths = DB::table('outward_attachments')->pluck('path');
        $this->assertNotEmpty($attachmentPaths);

        DemoDataManager::wipe($admin);

        foreach (['items', 'suppliers', 'categories', 'departments', 'machines', 'stock_movements', 'item_balances', 'outward_vouchers', 'outward_attachments', 'inward_transactions', 'supplier_returns', 'stock_verifications', 'recycle_bin_items'] as $table) {
            $this->assertSame(0, DB::table($table)->count(), "$table should be empty");
        }
        foreach ($attachmentPaths as $path) {
            Storage::disk(OutwardAttachment::DISK)->assertMissing($path);
        }
        $this->assertNull(User::where('email', DemoDataManager::OPERATOR_EMAIL)->first());
        $this->assertNotNull(User::find($admin->id));
        $this->assertGreaterThan(0, Uom::count());
        $this->assertNull(DemoDataManager::loadedAt());
        $this->assertDatabaseHas('audit_logs', ['action' => 'demo_data.deleted']);
        $this->assertSame(0, DB::table('audit_logs')->where('action', 'like', 'outward.%')->count(), 'demo audit noise removed');
        $this->assertSame('Vasavi Pipes Private Limited', Setting::get('company_name'));

        $this->assertTrue(DemoDataManager::canLoad(), 'a fresh demo can be loaded again');
    }

    public function test_load_is_refused_when_the_system_already_has_records(): void
    {
        $admin = $this->admin();
        Category::query()->create(['name' => 'Real category', 'status' => 'approved']);

        $this->assertFalse(DemoDataManager::canLoad());
        $this->expectException(RuntimeException::class);
        DemoDataManager::load($admin, false);
    }

    public function test_wipe_is_refused_once_real_data_exists(): void
    {
        $admin = $this->admin();
        DemoDataManager::load($admin, false);

        $this->travel(5)->minutes();
        Category::query()->create(['name' => 'Real category', 'status' => 'approved']);

        $this->assertFalse(DemoDataManager::canWipe());
        $this->assertNotNull(DemoDataManager::wipeBlockedReason());
        $itemsBefore = Item::count();

        try {
            DemoDataManager::wipe($admin);
            $this->fail('wipe should be refused');
        } catch (RuntimeException) {
            // expected
        }
        $this->assertSame($itemsBefore, Item::count());
    }

    public function test_wipe_is_refused_when_nothing_was_loaded_through_the_manager(): void
    {
        $admin = $this->admin();
        $this->assertNotNull(DemoDataManager::wipeBlockedReason());
        $this->expectException(RuntimeException::class);
        DemoDataManager::wipe($admin);
    }

    public function test_only_admins_can_use_the_manager_and_the_settings_page(): void
    {
        $this->seed(UomSeeder::class);
        $operator = User::factory()->create();

        $this->actingAs($operator);
        $this->assertFalse(SystemSettings::canAccess());

        $this->expectException(HttpException::class);
        DemoDataManager::load($operator, false);
    }
}
