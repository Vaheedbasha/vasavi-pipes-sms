<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Department;
use App\Models\DepartmentReturn;
use App\Models\InwardTransaction;
use App\Models\Item;
use App\Models\Machine;
use App\Models\OpeningStock;
use App\Models\OutwardVoucher;
use App\Models\RecycleBinItem;
use App\Models\StockMovement;
use App\Models\StockVerification;
use App\Models\Supplier;
use App\Models\SupplierReturn;
use App\Models\Uom;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Single source of the application's navigation (sidebar and command palette).
 *
 * Visibility comes from the same policies that protect the screens, so a link is shown only
 * when its screen would open. Screens not yet migrated to the new UI point at their Filament
 * equivalent (`/admin/...`, same session); each migration milestone flips its entries to `route`.
 */
class Navigation
{
    /**
     * @return list<array{label: string, icon: string, items: list<array{label: string, icon: string, url: string, active: bool, legacy: bool}>}>
     */
    public static function for(User $user, ?string $currentRoute = null): array
    {
        $groups = [];

        foreach (self::definition() as $group) {
            $items = [];

            foreach ($group['items'] as $item) {
                if (! self::allowed($user, $item['can'] ?? null)) {
                    continue;
                }

                $isRoute = isset($item['route']);
                $items[] = [
                    'label' => $item['label'],
                    'icon' => $item['icon'],
                    'url' => $isRoute ? route($item['route']) : url($item['path']),
                    'active' => $isRoute && $currentRoute === $item['route'],
                    'legacy' => ! $isRoute,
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
            ->flatMap(fn (array $g) => collect($g['items'])->map(fn (array $i) => ['label' => $i['label'], 'group' => $g['label'], 'url' => $i['url'], 'legacy' => $i['legacy']]))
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

        return Gate::forUser($user)->allows($can[0], $can[1]);
    }

    private static function definition(): array
    {
        return [
            ['label' => 'Dashboard', 'icon' => 'home', 'items' => [
                ['label' => 'Dashboard', 'icon' => 'home', 'route' => 'sms.home'],
            ]],
            ['label' => 'Stock Management', 'icon' => 'archive-box', 'items' => [
                ['label' => 'Opening Stock', 'icon' => 'flag', 'path' => '/admin/opening-stocks', 'can' => ['viewAny', OpeningStock::class]],
                ['label' => 'Inward', 'icon' => 'arrow-down-tray', 'path' => '/admin/inward-transactions', 'can' => ['viewAny', InwardTransaction::class]],
                ['label' => 'Outward', 'icon' => 'arrow-up-tray', 'path' => '/admin/outward-vouchers', 'can' => ['viewAny', OutwardVoucher::class]],
                ['label' => 'Department Returns', 'icon' => 'arrow-uturn-left', 'path' => '/admin/department-returns', 'can' => ['viewAny', DepartmentReturn::class]],
                ['label' => 'Supplier Returns', 'icon' => 'truck', 'path' => '/admin/supplier-returns', 'can' => ['viewAny', SupplierReturn::class]],
                ['label' => 'Stock Verification', 'icon' => 'clipboard-document-check', 'path' => '/admin/stock-verifications', 'can' => ['viewAny', StockVerification::class]],
                ['label' => 'Stock Ledger', 'icon' => 'book-open', 'path' => '/admin/stock-movements', 'can' => ['viewAny', StockMovement::class]],
            ]],
            ['label' => 'Master Management', 'icon' => 'rectangle-stack', 'items' => [
                ['label' => 'Units of Measure', 'icon' => 'scale', 'path' => '/admin/uoms', 'can' => ['viewAny', Uom::class]],
                ['label' => 'Categories', 'icon' => 'tag', 'path' => '/admin/categories', 'can' => ['viewAny', Category::class]],
                ['label' => 'Departments', 'icon' => 'building-office', 'path' => '/admin/departments', 'can' => ['viewAny', Department::class]],
                ['label' => 'Machines', 'icon' => 'cog-8-tooth', 'path' => '/admin/machines', 'can' => ['viewAny', Machine::class]],
                ['label' => 'Suppliers', 'icon' => 'building-storefront', 'path' => '/admin/suppliers', 'can' => ['viewAny', Supplier::class]],
                ['label' => 'Items', 'icon' => 'cube', 'path' => '/admin/items', 'can' => ['viewAny', Item::class]],
            ]],
            ['label' => 'Cost Centre Management', 'icon' => 'banknotes', 'items' => [
                ['label' => 'Cost Centre Consumption', 'icon' => 'banknotes', 'path' => '/admin/cost-centre/consumption', 'can' => 'admin'],
            ]],
            ['label' => 'Reports', 'icon' => 'chart-bar', 'items' => [
                ['label' => 'Overview', 'icon' => 'presentation-chart-line', 'path' => '/admin/analytics/overview'],
                ['label' => 'Stock Analysis', 'icon' => 'chart-bar', 'path' => '/admin/analytics/stock'],
                ['label' => 'Inward Analysis', 'icon' => 'chart-bar', 'path' => '/admin/analytics/inward'],
                ['label' => 'Consumption Analysis', 'icon' => 'chart-bar', 'path' => '/admin/analytics/consumption'],
                ['label' => 'Returns Analysis', 'icon' => 'chart-bar', 'path' => '/admin/analytics/returns'],
                ['label' => 'Verification Analysis', 'icon' => 'chart-bar', 'path' => '/admin/analytics/verification'],
                ['label' => 'Financial Year Comparison', 'icon' => 'chart-bar', 'path' => '/admin/analytics/financial-year'],
                ['label' => 'Detailed Reports', 'icon' => 'document-text', 'path' => '/admin/reports'],
            ]],
            ['label' => 'Administration & Control', 'icon' => 'shield-check', 'items' => [
                ['label' => 'Users', 'icon' => 'users', 'path' => '/admin/users', 'can' => ['viewAny', User::class]],
                ['label' => 'Audit Trail', 'icon' => 'clock', 'path' => '/admin/audit-logs', 'can' => ['viewAny', AuditLog::class]],
                ['label' => 'Recycle Bin', 'icon' => 'trash', 'path' => '/admin/recycle-bin-items', 'can' => ['viewAny', RecycleBinItem::class]],
                ['label' => 'Settings', 'icon' => 'cog-6-tooth', 'path' => '/admin/settings', 'can' => 'admin'],
            ]],
        ];
    }
}
