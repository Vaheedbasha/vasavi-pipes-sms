<?php

namespace Tests\Feature;

use App\Enums\VerificationStatus;
use App\Models\DepartmentReturn;
use App\Models\InwardTransaction;
use App\Models\Item;
use App\Models\ItemBalance;
use App\Models\OutwardVoucher;
use App\Models\StockMovement;
use App\Models\StockVerification;
use App\Models\SupplierReturn;
use App\Models\User;
use App\Services\StockLedger;
use Database\Seeders\UomSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DemoDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_refuses_outside_local_environment(): void
    {
        User::factory()->admin()->create();

        $this->artisan('sms:demo-data')->assertFailed();
        $this->assertSame(0, Item::count());
    }

    public function test_loads_consistent_demo_data_in_local(): void
    {
        Storage::fake('local');
        $this->seed(UomSeeder::class);
        User::factory()->admin()->create();
        $this->app['env'] = 'local';

        $this->artisan('sms:demo-data')->assertSuccessful();

        $this->assertSame(14 + 2, Item::count()); // 14 approved + 2 operator submissions
        $this->assertGreaterThan(0, InwardTransaction::where('status', 'draft')->count());
        $this->assertGreaterThan(0, OutwardVoucher::where('status', 'posted')->count());
        $this->assertSame(1, OutwardVoucher::where('status', 'reversed')->count());
        $this->assertSame(2, DepartmentReturn::count());
        $this->assertSame(1, StockVerification::where('status', VerificationStatus::PendingApproval->value)->count());
        $this->assertSame(1, StockVerification::where('status', VerificationStatus::Posted->value)->count());
        $this->assertGreaterThan(0, StockMovement::count());

        // Every balance must reconcile with the ledger it was built from.
        foreach (ItemBalance::all() as $balance) {
            $derived = StockLedger::derive(Item::findOrFail($balance->item_id));
            $this->assertSame($derived['quantity'], $balance->quantity);
            $this->assertSame($derived['stock_value'], $balance->stock_value);
        }

        $this->assertSame(5, SupplierReturn::count());

        // A second run is refused (never duplicates data).
        $this->artisan('sms:demo-data')->assertFailed();
    }
}
