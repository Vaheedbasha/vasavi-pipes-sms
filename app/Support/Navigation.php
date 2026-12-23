<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Department;
use App\Models\InwardTransaction;
use App\Models\Item;
use App\Models\Machine;
use App\Models\OpeningStock;
use App\Models\OutwardVoucher;
use App\Models\RecycleBinItem;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\Uom;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Single source of the application's navigation (sidebar and command palette).
 *
 * Visibility comes from the same policies that protect the screens, so a link is shown only
 * when its screen would open.
 */
class Navigation
{
    /**
     * @return list<array{label: string, icon: string, items: list<array{label: string, icon: string, url: string, active: bool}>}>
     */
    public static function for(User $user, ?string $currentRoute = null): array
    {
        $groups = [];

        foreach (self::definition() as $group) {
            $items = [];

            foreach ($group['items'] as $item) {
                if (! self::allowed($user, $item['can'] ?? null) || ! self::allowed($user, $item['also'] ?? null)) {
                    continue;
                }

                $items[] = [
                    'label' => $item['label'],
                    'icon' => $item['icon'],
                    'url' => route($item['route']),
                    // A detail or form page (sms.stock.inward.show) keeps its list entry highlighted.
                    'active' => ($currentRoute === $item['route'] || str_starts_with((string) $currentRoute, $item['route'].'.')),
                ];
            }

            if ($items !== []) {
                $groups[] = ['label' => $group['label'], 'icon' => $group['icon'], 'items' => $items];
            }
        }

        return $groups;
    }

    /** Flat list for the command palette. */
    public static function flat(User $user): array
    {
        return collect(self::for($user))
            ->flatMap(fn (array $g) => collect($g['items'])->map(fn (array $i) => ['label' => $i['label'], 'group' => $g['label'], 'url' => $i['url']]))
            ->values()
            ->all();
    }

    /** @param  array{0: string, 1?: class-string}|string|null  $can */
    private static function allowed(User $user, array|string|null $can): bool
    {
        if ($can === null) {
            return true;
        }

        if ($can === 'admin') {
            return $user->isAdmin();
        }

        if (is_string($can)) {
            return Gate::forUser($user)->allows($can);
        }

        return Gate::forUser($user)->allows($can[0], $can[1]);
    }

    private static function definition(): array
    {
        return [
            ['label' => 'Dashboard', 'icon' => 'home', 'items' => [
                ['label' => 'Dashboard', 'icon' => 'home', 'route' => 'sms.home', 'can' => 'dashboard.view'],
            ]],
            ['label' => 'Stock Management', 'icon' => 'archive-box', 'items' => [
                ['label' => 'Item Details', 'icon' => 'magnifying-glass', 'route' => 'sms.stock.item-details', 'can' => ['viewAny', Item::class], 'also' => ['viewAny', StockMovement::class]],
                ['label' => 'Opening Stock', 'icon' => 'flag', 'route' => 'sms.stock.opening', 'can' => ['viewAny', OpeningStock::class]],
                ['label' => 'Inward', 'icon' => 'arrow-down-tray', 'route' => 'sms.stock.inward', 'can' => ['viewAny', InwardTransaction::class]],
                ['label' => 'Outward', 'icon' => 'arrow-up-tray', 'route' => 'sms.stock.outward', 'can' => ['viewAny', OutwardVoucher::class]],
                ['label' => 'Stock Ledger', 'icon' => 'book-open', 'route' => 'sms.stock.ledger', 'can' => ['viewAny', StockMovement::class]],
            ]],
            ['label' => 'Master Management', 'icon' => 'rectangle-stack', 'items' => [
                ['label' => 'Units of Measure', 'icon' => 'scale', 'route' => 'sms.masters.uoms', 'can' => ['viewAny', Uom::class]],
                ['label' => 'Categories', 'icon' => 'tag', 'route' => 'sms.masters.categories', 'can' => ['viewAny', Category::class]],
                ['label' => 'Departments', 'icon' => 'building-office', 'route' => 'sms.masters.departments', 'can' => ['viewAny', Department::class]],
                ['label' => 'Machines', 'icon' => 'cog-8-tooth', 'route' => 'sms.masters.machines', 'can' => ['viewAny', Machine::class]],
                ['label' => 'Suppliers', 'icon' => 'building-storefront', 'route' => 'sms.masters.suppliers', 'can' => ['viewAny', Supplier::class]],
                ['label' => 'Items', 'icon' => 'cube', 'route' => 'sms.masters.items', 'can' => ['viewAny', Item::class]],
            ]],
            ['label' => 'Reports', 'icon' => 'chart-bar', 'items' => [
                ['label' => 'Stock Analysis', 'icon' => 'chart-bar', 'route' => 'sms.reports.stock', 'can' => 'reports.view'],
                ['label' => 'Inward Analysis', 'icon' => 'chart-bar', 'route' => 'sms.reports.inward', 'can' => 'reports.view'],
                ['label' => 'Consumption Analysis', 'icon' => 'chart-bar', 'route' => 'sms.reports.consumption', 'can' => 'reports.view'],
                ['label' => 'Financial Year Comparison', 'icon' => 'chart-bar', 'route' => 'sms.reports.financial-year', 'can' => 'reports.view'],
            ]],
            ['label' => 'Administration & Control', 'icon' => 'shield-check', 'items' => [
                ['label' => 'Users', 'icon' => 'users', 'route' => 'sms.admin.users', 'can' => ['viewAny', User::class]],
                ['label' => 'Roles', 'icon' => 'key', 'route' => 'sms.admin.roles', 'can' => 'admin'],
                ['label' => 'Audit Trail', 'icon' => 'clock', 'route' => 'sms.admin.audit', 'can' => ['viewAny', AuditLog::class]],
                ['label' => 'Recycle Bin', 'icon' => 'trash', 'route' => 'sms.admin.recycle', 'can' => ['viewAny', RecycleBinItem::class]],
                ['label' => 'Settings', 'icon' => 'cog-6-tooth', 'route' => 'sms.admin.settings', 'can' => 'admin'],
            ]],
        ];
    }
}
