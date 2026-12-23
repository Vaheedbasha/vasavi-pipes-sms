<?php

namespace App\Support;

/**
 * The permission catalogue: what an Admin can tick for a role. A key is "<module>.<action>".
 *
 * Admin always holds every permission and is not editable. Users, Roles, Settings, Audit Trail, Recycle Bin and backups
 * are Admin-only areas and are deliberately NOT permissions, so no custom role can hand them out.
 */
final class Permissions
{
    public const MONEY = 'money.view';

    /** @var array<string, string> action key => label */
    public const ACTIONS = [
        'view' => 'View',
        'create' => 'Create / draft',
        'edit' => 'Edit any',
        'post' => 'Post',
        'reverse' => 'Reverse',
        'approve' => 'Approve / reject',
        'deactivate' => 'Activate / deactivate',
        'export' => 'Export',
    ];

    /** @return array<string, array{label: string, group: string, actions: list<string>}> */
    public static function modules(): array
    {
        $master = ['view', 'create', 'edit', 'deactivate'];
        $approved = ['view', 'create', 'edit', 'approve', 'deactivate'];

        return [
            'dashboard' => ['label' => 'Dashboard', 'group' => 'Overview', 'actions' => ['view']],
            'items' => ['label' => 'Items', 'group' => 'Masters', 'actions' => $approved],
            'categories' => ['label' => 'Categories', 'group' => 'Masters', 'actions' => $approved],
            'suppliers' => ['label' => 'Suppliers', 'group' => 'Masters', 'actions' => $approved],
            'departments' => ['label' => 'Departments', 'group' => 'Masters', 'actions' => $master],
            'machines' => ['label' => 'Machines', 'group' => 'Masters', 'actions' => $master],
            'uoms' => ['label' => 'Units of measure', 'group' => 'Masters', 'actions' => $master],
            'opening' => ['label' => 'Opening Stock', 'group' => 'Stock', 'actions' => ['view', 'create', 'post', 'reverse', 'export']],
            'inward' => ['label' => 'Inward', 'group' => 'Stock', 'actions' => ['view', 'create', 'post', 'reverse', 'export']],
            'outward' => ['label' => 'Outward', 'group' => 'Stock', 'actions' => ['view', 'create', 'post', 'reverse', 'export']],
            'ledger' => ['label' => 'Stock Ledger', 'group' => 'Stock', 'actions' => ['view', 'export']],
            'reports' => ['label' => 'Reports', 'group' => 'Reports', 'actions' => ['view', 'export']],
        ];
    }

    /** Every valid permission key, including the stand-alone money permission. @return list<string> */
    public static function all(): array
    {
        $keys = [];
        foreach (self::modules() as $module => $def) {
            foreach ($def['actions'] as $action) {
                $keys[] = "{$module}.{$action}";
            }
        }
        $keys[] = self::MONEY;

        return $keys;
    }

    public static function isValid(string $key): bool
    {
        return in_array($key, self::all(), true);
    }

    /** What the built-in Stores Operator role holds on a fresh install: exactly the access Operators had before roles existed. @return list<string> */
    public static function storesOperatorDefaults(): array
    {
        return [
            'dashboard.view',
            'items.view', 'items.create', 'categories.view', 'categories.create', 'suppliers.view', 'suppliers.create',
            'opening.view', 'opening.create', 'opening.post', 'opening.export',
            'inward.view', 'inward.create', 'inward.post', 'inward.export',
            'outward.view', 'outward.create', 'outward.post', 'outward.export',
            'ledger.view', 'ledger.export',
            'reports.view', 'reports.export',
        ];
    }
}
