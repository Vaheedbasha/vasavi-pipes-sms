<?php

namespace App\Services;

use App\Models\OutwardAttachment;
use App\Models\Setting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Admin-triggered "load demo data" / "delete demo data" for evaluating the system.
 *
 * Safety design (owner decision): demo data may only be loaded into an EMPTY system, and it may only be wiped while the
 * data is still purely the demo set. The moment any real master or transaction record is created after the demo load,
 * the wipe is refused for good — real posted transactions can never be bulk-deleted. Users, UOMs and settings are kept.
 */
class DemoDataManager
{
    public const LOADED_AT = 'demo_data_loaded_at';

    public const STARTED_AT = 'demo_data_started_at';

    public const OPERATOR_EMAIL = 'operator@vasavi-demo.test';

    private static bool $running = false;

    /** Tables that hold business records (a row in any means the system is not empty / has real data). */
    private const BUSINESS_TABLES = [
        'categories', 'items', 'suppliers', 'departments', 'machines',
        'opening_stocks', 'inward_transactions', 'outward_vouchers', 'stock_movements',
    ];

    /** Wiped in this order with FK checks off. Users, UOMs, settings, audit logs and sessions are NOT in this list. */
    private const WIPE_TABLES = [
        'stock_movements', 'item_balances', 'opening_stock_lines', 'opening_stocks',
        'inward_lines', 'inward_transactions', 'outward_attachments', 'outward_lines', 'outward_vouchers',
        'recycle_bin_items', 'items', 'suppliers', 'categories', 'department_machine', 'machines', 'departments',
    ];

    /** The demo commands normally refuse to run outside the local environment; the manager lifts that for its own run. */
    public static function isRunning(): bool
    {
        return self::$running;
    }

    public static function loadedAt(): ?Carbon
    {
        $v = Setting::get(self::LOADED_AT);

        return $v ? Carbon::parse($v) : null;
    }

    public static function systemIsEmpty(): bool
    {
        foreach (self::BUSINESS_TABLES as $table) {
            if (DB::table($table)->exists()) {
                return false;
            }
        }

        return true;
    }

    public static function canLoad(): bool
    {
        return self::loadedAt() === null && self::systemIsEmpty();
    }

    /** True once any business record exists that was created after the demo load finished. */
    public static function realDataExists(): bool
    {
        $loaded = self::loadedAt();
        if (! $loaded) {
            return false;
        }
        foreach (self::BUSINESS_TABLES as $table) {
            if (Schema::hasColumn($table, 'created_at') && DB::table($table)->where('created_at', '>', $loaded)->exists()) {
                return true;
            }
        }

        return false;
    }

    public static function canWipe(): bool
    {
        return self::loadedAt() !== null && ! self::realDataExists();
    }

    /** Why a button is unavailable, or null when it can be used. */
    public static function loadBlockedReason(): ?string
    {
        if (self::loadedAt() !== null) {
            return 'Demo data is already loaded. Delete it first to load a fresh set.';
        }
        if (! self::systemIsEmpty()) {
            return 'The system already contains records. Demo data can only be loaded into an empty system.';
        }

        return null;
    }

    public static function wipeBlockedReason(): ?string
    {
        if (self::loadedAt() === null) {
            return 'No demo data has been loaded through this screen.';
        }
        if (self::realDataExists()) {
            return 'Real records have been added since the demo data was loaded, so it can no longer be deleted in bulk.';
        }

        return null;
    }

    /**
     * Loads the demo set through the real posting services.
     *
     * @return array{operator_password: ?string, extended: bool}
     */
    public static function load(User $by, bool $extended): array
    {
        abort_unless($by->isAdmin(), 403);
        if ($reason = self::loadBlockedReason()) {
            throw new RuntimeException($reason);
        }

        @set_time_limit(0);
        @ignore_user_abort(true);

        $started = now();
        Setting::put(self::STARTED_AT, $started->toDateTimeString());
        self::$running = true;

        try {
            if (Artisan::call('sms:demo-data') !== 0) {
                throw new RuntimeException('Demo data could not be loaded: '.trim(Artisan::output()));
            }
            $password = preg_match('/Operator password \(shown once\): (\S+)/', Artisan::output(), $m) ? $m[1] : null;

            if ($extended && Artisan::call('sms:demo-data-more') !== 0) {
                throw new RuntimeException('The extended history could not be loaded: '.trim(Artisan::output()));
            }
        } catch (\Throwable $e) {
            // Leave nothing half-loaded: roll the system back to empty so the load can be retried.
            self::wipeEverything();
            Setting::remove(self::STARTED_AT, self::LOADED_AT);
            throw $e;
        } finally {
            self::$running = false;
        }

        // Recorded at the END so that anything created afterwards is, by definition, not demo data.
        Setting::put(self::LOADED_AT, now()->toDateTimeString());
        AuditLogger::record('demo_data.loaded', null, after: ['extended' => $extended], actor: $by);

        return ['operator_password' => $password, 'extended' => $extended];
    }

    public static function wipe(User $by): void
    {
        abort_unless($by->isAdmin(), 403);
        if ($reason = self::wipeBlockedReason()) {
            throw new RuntimeException($reason);
        }

        $started = Setting::get(self::STARTED_AT);
        $loaded = self::loadedAt();

        self::wipeEverything();

        // Remove the audit trail and notifications that the demo load itself generated; everything else stays.
        if ($started && $loaded) {
            DB::table('audit_logs')->whereBetween('created_at', [$started, $loaded])->where('action', 'not like', 'auth.%')->delete();
            DB::table('notifications')->whereBetween('created_at', [$started, $loaded])->delete();
        }

        Setting::remove(self::STARTED_AT, self::LOADED_AT);

        AuditLogger::record('demo_data.deleted', null, actor: $by);
    }

    /** Command-line clear-out (sms:reset-data): same tables as the demo delete, without the "demo only" guard. */
    public static function reset(): void
    {
        self::wipeEverything();
        DB::table('notifications')->delete();
        Setting::remove(self::STARTED_AT, self::LOADED_AT);
        AuditLogger::record('data.reset', null);
    }

    private static function wipeEverything(): void
    {
        foreach (['outward_attachments'] as $table) {
            foreach (DB::table($table)->pluck('path') as $path) {
                Storage::disk(OutwardAttachment::DISK)->delete($path);
            }
        }

        foreach (DB::table('items')->whereNotNull('photo_path')->pluck('photo_path') as $path) {
            ItemPhoto::delete($path);
        }

        Schema::disableForeignKeyConstraints();
        try {
            foreach (self::WIPE_TABLES as $table) {
                DB::table($table)->truncate();
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        User::query()->where('email', self::OPERATOR_EMAIL)->get()->each->delete();
    }
}
