<?php

namespace App\Services;

use App\Filament\Pages\ReportViewer;
use App\Models\Item;
use App\Models\Setting;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * In-app (bell) notifications. Email delivery is intentionally NOT active yet: mail configuration is
 * pending, so the optional email copy only fires when Admin enables it in Settings AND a notification
 * address is set. Notification failures never block the business transaction.
 */
class Notifier
{
    public static function admins(string $title, string $body = '', ?string $url = null, string $icon = 'heroicon-o-bell', string $color = 'primary'): void
    {
        self::safely(function () use ($title, $body, $url, $icon, $color) {
            $admins = User::query()->where('is_active', true)->get()->filter(fn (User $u) => $u->isAdmin());
            foreach ($admins as $admin) {
                self::send($admin, $title, $body, $url, $icon, $color);
            }
            self::email($title, $body);
        });
    }

    public static function user(?User $user, string $title, string $body = '', ?string $url = null, string $icon = 'heroicon-o-bell', string $color = 'primary'): void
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
                ->whereRaw('COALESCE((SELECT quantity FROM item_balances WHERE item_balances.item_id = items.id), 0) <= items.min_stock')->get();

            foreach ($items as $item) {
                if (Cache::add('lowstock-notified:'.$item->id, 1, now()->addDay())) {
                    self::admins('Low stock: '.$item->name, "{$item->code} is at or below its minimum stock.", ReportViewer::getUrl(['report' => 'current-stock']), 'heroicon-o-exclamation-triangle', 'danger');
                }
            }
        });
    }

    private static function send(User $user, string $title, string $body, ?string $url, string $icon, string $color): void
    {
        $n = Notification::make()->title($title)->body($body ?: null)->icon($icon)->color($color);
        if ($url) {
            $n->actions([Action::make('open')->label('Open')->url($url)->markAsRead()]);
        }
        $n->sendToDatabase($user);
    }

    private static function email(string $title, string $body): void
    {
        $to = trim((string) Setting::get('notification_email'));
        if ($to === '' || Setting::get('email_notifications_enabled') !== '1') {
            return;
        }

        Mail::raw($body !== '' ? $body : $title, fn ($m) => $m->to($to)->subject('[Vasavi SMS] '.$title));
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
