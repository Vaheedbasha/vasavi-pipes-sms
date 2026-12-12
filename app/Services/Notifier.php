<?php

namespace App\Services;

use App\Mail\SystemNotice;
use App\Models\Item;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\InAppNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * In-app (bell) notifications, with an optional email copy that fires only when an Admin has enabled it in Settings
 * AND saved a notification address. Notification failures never block the business transaction.
 */
class Notifier
{
    /** @param array<string, string> $facts extra label => value rows for the email copy */
    public static function admins(string $title, string $body = '', ?string $url = null, string $icon = 'bell', string $color = 'primary', array $facts = []): void
    {
        self::safely(function () use ($title, $body, $url, $icon, $color, $facts) {
            $admins = User::query()->where('is_active', true)->get()->filter(fn (User $u) => $u->isAdmin());
            foreach ($admins as $admin) {
                self::send($admin, $title, $body, $url, $icon, $color);
            }
            self::email($title, $body, $url, $color, $facts);
        });
    }

    public static function user(?User $user, string $title, string $body = '', ?string $url = null, string $icon = 'bell', string $color = 'primary'): void
    {
        if ($user === null) {
            return;
        }

        self::safely(fn () => self::send($user, $title, $body, $url, $icon, $color));
    }

    /** Alerts Admins once per item per day when posted stock falls to or below its minimum. */
    public static function lowStockCheck(array $itemIds): void
    {
        if (Setting::get('notify_low_stock') !== '1') {
            return;
        }

        self::safely(function () use ($itemIds) {
            $items = Item::query()->whereIn('id', $itemIds)->where('min_stock', '>', 0)
                ->whereRaw('COALESCE((SELECT quantity FROM item_balances WHERE item_balances.item_id = items.id), 0) <= items.min_stock')
                ->with(['uom', 'balance'])->get();

            foreach ($items as $item) {
                if (Cache::add('lowstock-notified:'.$item->id, 1, now()->addDay())) {
                    $qty = fn (mixed $value): string => trim(number_format((float) $value, 2).' '.$item->uom?->name);
                    self::admins('Low stock: '.$item->name, "{$item->code} is at or below its minimum stock.", route('sms.masters.items', ['filters' => ['stock' => 'low']], absolute: false), 'exclamation-triangle', 'danger', [
                        'Item' => $item->name,
                        'Item code' => $item->code,
                        'In stock now' => $qty($item->balance?->quantity),
                        'Minimum level' => $qty($item->min_stock),
                    ]);
                }
            }
        });
    }

    private static function send(User $user, string $title, string $body, ?string $url, string $icon, string $color): void
    {
        $user->notify(new InAppNotification($title, $body, $url, $icon, $color));
    }

    private static function email(string $title, string $body, ?string $url, string $tone, array $facts): void
    {
        $to = trim((string) Setting::get('notification_email'));
        if ($to === '' || Setting::get('email_notifications_enabled') !== '1') {
            return;
        }

        Mail::to($to)->send(new SystemNotice($title, $body, $url, $tone, $facts));
    }

    private static function safely(callable $fn): void
    {
        try {
            $fn();
        } catch (Throwable $e) {
            Log::warning('Notification failed: '.$e->getMessage());
        }
    }
}
