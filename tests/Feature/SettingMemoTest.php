<?php

namespace Tests\Feature;

use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Audit finding P1: settings are read once per request, and writes are still seen immediately. */
class SettingMemoTest extends TestCase
{
    use RefreshDatabase;

    public function test_many_reads_in_one_request_cost_at_most_one_lookup(): void
    {
        Setting::get('fy_start_month'); // warm: first read may hit the cache store

        $queries = 0;
        DB::listen(function () use (&$queries) {
            $queries++;
        });

        for ($i = 0; $i < 50; $i++) {
            Setting::get('fy_start_month');
            Setting::int('recycle_retention_days', 30);
        }

        $this->assertSame(0, $queries);
    }

    public function test_a_write_is_visible_to_the_next_read(): void
    {
        $this->assertSame('4', Setting::get('fy_start_month'));

        Setting::put('fy_start_month', '1');
        $this->assertSame('1', Setting::get('fy_start_month'));

        Setting::remove('fy_start_month');
        $this->assertSame('4', Setting::get('fy_start_month'));
    }
}
