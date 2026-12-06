<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\ItemBalance;
use App\Models\OutwardVoucher;
use App\Models\User;
use App\Services\StockLedger;
use Database\Seeders\UomSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DemoDataMoreTest extends TestCase
{
    use RefreshDatabase;

    public function test_extended_history_is_consistent_and_runs_once(): void
    {
        Storage::fake('local');
        $this->seed(UomSeeder::class);
        User::factory()->admin()->create();
        $this->app['env'] = 'local';

        $this->artisan('sms:demo-data-more')->assertFailed(); // needs the basic set first
        $this->artisan('sms:demo-data')->assertSuccessful();
        $this->artisan('sms:demo-data-more')->assertSuccessful();

        $this->assertGreaterThan(30, Item::count());
        $this->assertGreaterThan(100, OutwardVoucher::where('status', 'posted')->count());
        foreach (ItemBalance::all() as $balance) {
            $this->assertTrue(bccomp($balance->quantity, '0', 2) >= 0, 'negative stock');
            $derived = StockLedger::derive(Item::findOrFail($balance->item_id));
            $this->assertSame($derived['quantity'], $balance->quantity);
            $this->assertSame($derived['stock_value'], $balance->stock_value);
        }

        $this->artisan('sms:demo-data-more')->assertFailed(); // never duplicates
    }
}
