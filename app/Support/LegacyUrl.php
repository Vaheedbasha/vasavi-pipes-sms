<?php

namespace App\Support;

/**
 * Maps a link into the earlier admin panel (`/admin/...`) to the matching screen of the application (`/app/...`).
 * Old bookmarks and notifications already stored in the database still point at the old addresses.
 */
class LegacyUrl
{
    /** @var array<string, string> first path segment of the old panel => page of the application */
    private const MAP = [
        'categories' => 'masters/categories',
        'items' => 'masters/items',
        'suppliers' => 'masters/suppliers',
        'departments' => 'masters/departments',
        'machines' => 'masters/machines',
        'uoms' => 'masters/uoms',
        'opening-stocks' => 'stock/opening',
        'inward-transactions' => 'stock/inward',
        'outward-vouchers' => 'stock/outward',
        'stock-movements' => 'stock/ledger',
        'users' => 'admin/users',
        'audit-logs' => 'admin/audit-trail',
        'recycle-bin-items' => 'admin/recycle-bin',
        'system-settings' => 'admin/settings',
        'settings' => 'admin/settings',
    ];

    /** The new address for an old-panel path or URL; null when the link is not into the old panel. */
    public static function translate(string $url): ?string
    {
        $path = (string) parse_url($url, PHP_URL_PATH);

        if ($path !== '/admin' && ! str_starts_with($path, '/admin/')) {
            return null;
        }

        $segment = explode('/', trim(substr($path, strlen('/admin')), '/'))[0] ?? '';

        return '/app'.(isset(self::MAP[$segment]) ? '/'.self::MAP[$segment] : '');
    }
}
