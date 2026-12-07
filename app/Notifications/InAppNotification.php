<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * A bell notification, stored in the database. The stored shape (title, body, actions[0].url) is the one the bell reads and
 * the one earlier notifications already have, so old and new rows display alike.
 */
class InAppNotification extends Notification
{
    public function __construct(
        private readonly string $title,
        private readonly string $body = '',
        private readonly ?string $url = null,
        private readonly string $icon = 'bell',
        private readonly string $color = 'primary',
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        return [
            'title' => $this->title,
            'body' => $this->body !== '' ? $this->body : null,
            'icon' => $this->icon,
            'color' => $this->color,
            'actions' => $this->url ? [['name' => 'open', 'label' => 'Open', 'url' => $this->url]] : [],
        ];
    }
}
