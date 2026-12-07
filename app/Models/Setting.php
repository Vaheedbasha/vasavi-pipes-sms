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
        'backup_retention_days' => '14',
        'fy_start_month' => '4',
        'company_name' => 'Vasavi Pipes Private Limited',
    ];

    public static function get(string $key, ?string $default = null): ?string
    {
        $all = Cache::rememberForever('app_settings', fn () => static::query()->pluck('value', 'key')->all());

        return $all[$key] ?? self::DEFAULTS[$key] ?? $default;
    }

    public static function put(string $key, ?string $value): void
    {
        static::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget('app_settings');
    }

    public static function remove(string ...$keys): void
    {
        static::query()->whereIn('key', $keys)->delete();
        Cache::forget('app_settings');
    }

    public static function int(string $key, int $default): int
    {
        return (int) (static::get($key) ?: $default);
    }
}
