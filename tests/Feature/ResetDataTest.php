<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Uom;
use App\Models\User;
use App\Services\DemoDataManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Truncating tables ends the test transaction, so the next test gets a freshly migrated database. */
class ResetDataTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        parent::tearDown();
        RefreshDatabaseState::$migrated = false;
    }

    public function test_it_needs_the_exact_confirmation(): void
    {
        Category::create(['name' => 'Mech']);

        $this->artisan('sms:reset-data')->expectsQuestion('Type DELETE ALL DATA to continue', 'yes')->assertFailed();

        $this->assertSame(1, DB::table('categories')->count());
    }

    public function test_it_backs_up_then_empties_business_data_and_keeps_users_and_units(): void
    {
        Storage::fake('backups');
        $admin = User::factory()->admin()->create();
        Uom::create(['name' => 'Nos']);
        Category::create(['name' => 'Mech']);

        $this->artisan('sms:reset-data')->expectsQuestion('Type DELETE ALL DATA to continue', 'DELETE ALL DATA')->assertSuccessful();

        $this->assertCount(1, Storage::disk('backups')->files('db'));
        $this->assertTrue(DemoDataManager::systemIsEmpty());
        $this->assertTrue(DemoDataManager::canLoad());
        $this->assertModelExists($admin);
        $this->assertSame(1, DB::table('uoms')->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'data.reset']);
    }

    public function test_a_sign_in_and_sign_out_are_each_recorded_once(): void
    {
        $user = User::factory()->create();

        Auth::login($user);
        Auth::logout();

        $this->assertSame(1, DB::table('audit_logs')->where('action', 'auth.login')->count());
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'auth.logout')->count());
    }
}
