<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Department / Machine / Item consumption (docs 02 §4). Admin-only: it exposes monetary values.
 *
 * Net consumption = posted Outward issue value − posted Department Return accepted value (valued at the
 * ORIGINAL Outward cost). Reversed vouchers and returns are excluded. Opening Stock, Inward,
 * Supplier Returns and stock adjustments are not read at all.
 */
class ConsumptionReport
{
    public const NOT_SPECIFIED = 'Machine Not Specified';

    public const GROUPS = ['department_machine', 'department', 'machine', 'item', 'category', 'month', 'month_of_year', 'financial_year'];

    /** Financial year starts 1 April (docs 02 §5). */
    public static function financialYearStart(?CarbonImmutable $on = null): CarbonImmutable
    {
        $on ??= CarbonImmutable::today();
        $year = $on->month >= 4 ? $on->year : $on->year - 1;

        return CarbonImmutable::create($year, 4, 1)->startOfDay();
    }

    /**
     * @param  array{from?: ?string, to?: ?string, department_id?: ?int, machine_id?: ?string, category_id?: ?int, item_id?: ?int}  $filters
     *                                                                                                                                        machine_id may be a machine id or 'none' for "Machine Not Specified".
     * @return Collection<int, array{key: string, department: ?string, machine: ?string, item: ?string, category: ?string, month: ?string, outward_qty: string, outward_value: string, return_value: string, net_value: string}>
     */
    public static function run(User $actor, array $filters, string $groupBy = 'department_machine'): Collection
    {
        if (! $actor->isAdmin()) {
            throw new AuthorizationException('Cost Centre reports are Admin-only.');
        }

        if (! in_array($groupBy, self::GROUPS, true)) {
            throw new InvalidArgumentException('Unknown grouping.');
        }

        $out = DB::table('outward_lines as l')
            ->join('outward_vouchers as v', 'v.id', '=', 'l.outward_voucher_id')
            ->where('v.status', 'posted')
            ->selectRaw('v.transaction_date AS d, v.department_id, l.machine_id, l.item_id, l.quantity AS oq, l.issue_value AS ov, 0 AS rv');

        $ret = DB::table('department_return_lines as rl')
            ->join('department_returns as r', 'r.id', '=', 'rl.department_return_id')
            ->join('outward_lines as l', 'l.id', '=', 'rl.outward_line_id')
            ->where('r.status', 'posted')
            ->selectRaw('r.transaction_date AS d, l.department_id, l.machine_id, rl.item_id, 0 AS oq, 0 AS ov, rl.return_value AS rv');

        $base = DB::query()->fromSub($out->unionAll($ret), 'x')
            ->join('departments as dep', 'dep.id', '=', 'x.department_id')
            ->leftJoin('machines as m', 'm.id', '=', 'x.machine_id')
            ->join('items as i', 'i.id', '=', 'x.item_id')
            ->join('categories as c', 'c.id', '=', 'i.category_id');

        $base->when($filters['from'] ?? null, fn ($q, $v) => $q->where('x.d', '>=', $v))
            ->when($filters['to'] ?? null, fn ($q, $v) => $q->where('x.d', '<=', $v))
            ->when($filters['department_id'] ?? null, fn ($q, $v) => $q->where('x.department_id', $v))
            ->when($filters['category_id'] ?? null, fn ($q, $v) => $q->where('i.category_id', $v))
            ->when($filters['item_id'] ?? null, fn ($q, $v) => $q->where('x.item_id', $v));

        $machine = $filters['machine_id'] ?? null;
        if ($machine === 'none') {
            $base->whereNull('x.machine_id');
        } elseif ($machine) {
            $base->where('x.machine_id', $machine);
        }

        [$keyCols, $labelCols, $labelGroup] = match ($groupBy) {
            'department_machine' => ['x.department_id, x.machine_id', 'dep.name AS department, m.name AS machine', 'dep.name, m.name'],
            'department' => ['x.department_id', 'dep.name AS department', 'dep.name'],
            'machine' => ['x.machine_id', 'm.name AS machine', 'm.name'],
            'item' => ['x.item_id', "CONCAT(i.code, ' – ', i.name) AS item", 'i.code, i.name'],
            'category' => ['i.category_id', 'c.name AS category', 'c.name'],
            'month' => ["DATE_FORMAT(x.d, '%Y-%m')", "DATE_FORMAT(x.d, '%Y-%m') AS month", "DATE_FORMAT(x.d, '%Y-%m')"],
            // Calendar month across all years in range (Jan..Dec), labelled by name.
            'month_of_year' => ['MONTH(x.d)', 'MONTHNAME(x.d) AS period', 'MONTHNAME(x.d)'],
            // Financial year runs 1 April - 31 March (docs 02 §5).
            'financial_year' => [
                'CASE WHEN MONTH(x.d) >= 4 THEN YEAR(x.d) ELSE YEAR(x.d) - 1 END',
                "CONCAT('FY ', CASE WHEN MONTH(x.d) >= 4 THEN YEAR(x.d) ELSE YEAR(x.d) - 1 END, '-', RIGHT(CASE WHEN MONTH(x.d) >= 4 THEN YEAR(x.d) ELSE YEAR(x.d) - 1 END + 1, 2)) AS period",
                'period',
            ],
        };

        $order = match ($groupBy) {
            'month' => 'month',
            'month_of_year' => 'MONTH(x.d)',
            'financial_year' => 'period',
            default => 'net DESC',
        };

        $rows = $base
            ->selectRaw("{$labelCols}, SUM(x.oq) AS outward_qty, SUM(x.ov) AS outward_value, SUM(x.rv) AS return_value, SUM(x.ov) - SUM(x.rv) AS net")
            ->groupByRaw($keyCols.', '.$labelGroup)
            ->orderByRaw($order)
            ->get();

        return $rows->map(function ($r) use ($groupBy) {
            $net = bcsub((string) $r->outward_value, (string) $r->return_value, 6);

            return [
                'key' => $groupBy,
                'department' => $r->department ?? null,
                'machine' => property_exists($r, 'machine') ? ($r->machine ?? self::NOT_SPECIFIED) : null,
                'item' => $r->item ?? null,
                'category' => $r->category ?? null,
                'month' => $r->month ?? null,
                'period' => $r->period ?? null,
                'outward_qty' => bcadd((string) $r->outward_qty, '0', 2),
                'outward_value' => bcadd((string) $r->outward_value, '0', 2),
                'return_value' => bcadd((string) $r->return_value, '0', 2),
                'net_value' => bcadd($net, '0', 2),
            ];
        });
    }

    /** @param  Collection<int, array<string, mixed>>  $rows */
    public static function totals(Collection $rows): array
    {
        return [
            'outward_value' => $rows->reduce(fn (string $c, array $r) => bcadd($c, $r['outward_value'], 2), '0.00'),
            'return_value' => $rows->reduce(fn (string $c, array $r) => bcadd($c, $r['return_value'], 2), '0.00'),
            'net_value' => $rows->reduce(fn (string $c, array $r) => bcadd($c, $r['net_value'], 2), '0.00'),
        ];
    }
}
