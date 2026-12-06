<?php

namespace App\Filament\Support;

use Filament\AvatarProviders\Contracts\AvatarProvider;
use Illuminate\Database\Eloquent\Model;

/**
 * Renders the user's initials as an inline SVG. Filament's default provider fetches an image
 * from an external website, which leaks the user's name to a third party and slows every page.
 */
class InitialsAvatarProvider implements AvatarProvider
{
    public function get(Model $record): string
    {
        $name = trim((string) ($record->name ?? ''));
        $words = preg_split('/\s+/', $name, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $initials = mb_strtoupper(collect($words)->take(2)->map(fn ($w) => mb_substr($w, 0, 1))->implode('')) ?: '?';
        $initials = htmlspecialchars($initials, ENT_QUOTES);

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" fill="#2457C5"/>'
            .'<text x="32" y="32" dy=".35em" text-anchor="middle" fill="#FFFFFF" font-family="Inter,Arial,sans-serif" font-size="26" font-weight="600">'.$initials.'</text></svg>';

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
