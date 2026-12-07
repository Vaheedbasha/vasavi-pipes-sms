<?php

namespace App\Livewire\Shell;

use App\Support\LegacyUrl;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * Top-bar bell. Reads the same stored notifications the services already write through Notifier,
 * so nothing changes in how alerts are raised; only where they are shown.
 */
class NotificationBell extends Component
{
    public function open(string $id): void
    {
        $notification = Auth::user()->notifications()->whereKey($id)->first();

        if (! $notification) {
            return;
        }

        $notification->markAsRead();

        $url = self::linkFor($notification->data);

        if ($url !== null) {
            $this->redirect($url);
        }
    }

    public function markAllRead(): void
    {
        Auth::user()->unreadNotifications()->update(['read_at' => now()]);
    }

    /** Only same-site links are followed; anything else is ignored. */
    public static function linkFor(array $data): ?string
    {
        $url = $data['actions'][0]['url'] ?? null;

        if (! is_string($url) || $url === '') {
            return null;
        }

        $sameSite = (str_starts_with($url, '/') && ! str_starts_with($url, '//'))
            || parse_url($url, PHP_URL_HOST) === parse_url(url('/'), PHP_URL_HOST);

        if (! $sameSite) {
            return null;
        }

        // Notifications stored before the new UI link into the old admin panel; send them to the matching screen.
        return LegacyUrl::translate($url) ?? $url;
    }

    public function render(): View
    {
        $user = Auth::user();

        return view('livewire.shell.notification-bell', [
            'unread' => $user->unreadNotifications()->count(),
            'items' => $user->unreadNotifications()->latest()->limit(8)->get()->map(fn ($n) => [
                'id' => $n->getKey(),
                'title' => (string) ($n->data['title'] ?? 'Notification'),
                'body' => (string) ($n->data['body'] ?? ''),
                'when' => $n->created_at?->diffForHumans(),
                'linked' => self::linkFor($n->data) !== null,
            ]),
        ]);
    }
}
