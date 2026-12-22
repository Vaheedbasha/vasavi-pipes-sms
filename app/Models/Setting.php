<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/** Key/value system settings (Admin only). Defaults live here so a fresh install works with no rows. */
class Setting extends Model
{
    protected $table = 'app_settings';

    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    public const DEFAULTS = [
        'notification_email' => '',
        'email_notifications_enabled' => '0',
        'notify_low_stock' => '1',
        'recycle_retention_days' => '30',
        'backup_retention_days' => '30',
        'fy_start_month' => '4',
        'company_name' => 'Vasavi Pipes Private Limited',
    ];

    /** The notification addresses: one or several, separated by commas, semicolons, spaces or new lines. @return list<string> */
    public static function notificationEmails(): array
    {
        return self::splitEmails((string) self::get('notification_email'));
    }

    /** @return list<string> */
    public static function splitEmails(string $text): array
    {
        return array_values(array_unique(array_filter(array_map('trim', preg_split('/[\s,;]+/', $text) ?: []))));
    }

    /** Container binding that holds the settings for the rest of the current request (see stored()). */
    private const MEMO = 'sms.settings.memo';

    /**
     * All stored settings. Memoised for the request in the container (so every test and every request starts clean):
     * pages call get() dozens of times, and each call used to hit the database cache store again.
     */
    private static function stored(): array
    {
        $app = app();

        if (! $app->bound(self::MEMO)) {
            $app->instance(self::MEMO, Cache::rememberForever('app_settings', fn () => static::query()->pluck('value', 'key')->all()));
        }

        return $app->make(self::MEMO);
    }

    private static function dropMemo(): void
    {
        Cache::forget('app_settings');
        app()->forgetInstance(self::MEMO);
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        return self::stored()[$key] ?? self::DEFAULTS[$key] ?? $default;
    }

    public static function put(string $key, ?string $value): void
    {
        static::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        self::dropMemo();
    }

    public static function remove(string ...$keys): void
    {
        static::query()->whereIn('key', $keys)->delete();
        self::dropMemo();
    }

    public static function int(string $key, int $default): int
    {
        return (int) (static::get($key) ?: $default);
    }
}
