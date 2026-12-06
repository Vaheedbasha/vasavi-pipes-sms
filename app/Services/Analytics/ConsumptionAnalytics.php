<?php

namespace App\Services\Analytics;

use App\Models\User;
use App\Services\ConsumptionReport;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Single source of truth for every consumption chart, KPI and detail table.
 *
 * Net consumption = posted Outward issue value/quantity - posted Department Return ACCEPTED value/quantity
 * (valued at the original Outward cost). Rejected quantities, Supplier Returns, Opening Stock, Inward and
 * stock-verification adjustments are never read. A return is attributed to the period of the RETURN date
 * (the same rule as the Cost Centre screen).
 *
 * Monetary columns are only selected for Admin; for anyone else they are replaced by a constant 0 in SQL,
 * so cost data never leaves the database.
 */
class ConsumptionAnalytics
{
    private const GROUPS = [
        'department' => ['x.department_id', 'dep.name', 'dep.name'],
        'machine' => ["CONCAT(x.department_id, '-', COALESCE(x.machine_id, 0))", "CONCAT(dep.name, ' – ', COALESCE(m.name, '".ConsumptionReport::NOT_SPECIFIED."'))", 'dep.name, m.name, x.machine_id'],
        'item' => ['x.item_id', "CONCAT(i.code, ' – ', i.name)", 'i.code, i.name'],
        'category' => ['c.id', 'c.name', 'c.name'],
        'month' => ["DATE_FORMAT(x.d, '%Y-%m')", "DATE_FORMAT(x.d, '%Y-%m')", 'gkey'],
        'uom' => ['u.id', 'u.name', 'u.name'],
    ];

    public function __construct(private readonly User $user) {}

    public function isAdmin(): bool
    {
        return $this->user->isAdmin();
    }

    private function base(AnalyticsFilters $f): Builder
    {
        $money = $this->isAdmin();

        $out = DB::table('outward_lines as l')
            ->join('outward_vouchers as v', 'v.id', '=', 'l.outward_voucher_id')
            ->where('v.status', 'posted')
            ->selectRaw('v.transaction_date AS d, v.department_id, l.machine_id, l.item_id, l.quantity AS oq, 0 AS rq, '.($money ? 'l.issue_value' : '0').' AS ov, 0 AS rv');

        $ret = DB::table('department_return_lines as rl')
            ->join('department_returns as r', 'r.id', '=', 'rl.department_return_id')
            ->join('outward_lines as l', 'l.id', '=', 'rl.outward_line_id')
            ->where('r.status', 'posted')
            ->selectRaw('r.transaction_date AS d, l.department_id, l.machine_id, rl.item_id, 0 AS oq, rl.accepted_quantity AS rq, 0 AS ov, '.($money ? 'rl.return_value' : '0').' AS rv');

        $q = DB::query()->fromSub($out->unionAll($ret), 'x')
            ->join('departments as dep', 'dep.id', '=', 'x.department_id')
            ->leftJoin('machines as m', 'm.id', '=', 'x.machine_id')
            ->join('items as i', 'i.id', '=', 'x.item_id')
            ->join('categories as c', 'c.id', '=', 'i.category_id')
            ->join('uoms as u', 'u.id', '=', 'i.uom_id');

        [$from, $to] = $f->dateRange();
        $q->when($from, fn ($q, $v) => $q->where('x.d', '>=', $v))
            ->when($to, fn ($q, $v) => $q->where('x.d', '<=', $v))
            ->when($f->departmentId, fn ($q, $v) => $q->where('x.department_id', $v))
            ->when($f->categoryId, fn ($q, $v) => $q->where('i.category_id', $v))
            ->when($f->itemId, fn ($q, $v) => $q->where('x.item_id', $v))
            ->when($f->uomId, fn ($q, $v) => $q->where('i.uom_id', $v));

        if ($f->machine === 'none') {
            $q->whereNull('x.machine_id');
        } elseif ($f->machine) {
            $q->where('x.machine_id', (int) $f->machine);
        }

        return $q;
    }

    /**
     * @return Collection<int, array<string, mixed>> rows: key, label, uom, outward_qty, return_qty, net_qty and (Admin) outward_value, return_value, net_value
     */
    public function grouped(string $group, AnalyticsFilters $f, ?int $limit = null): Collection
    {
        if (! isset(self::GROUPS[$group])) {
            throw new InvalidArgumentException('Unknown grouping.');
        }

        [$key, $label, $groupBy] = self::GROUPS[$group];
        $money = $this->isAdmin();

        $q = $this->base($f)->selectRaw("{$key} AS gkey, {$label} AS glabel, ".($group === 'item' ? 'u.name AS uom, ' : "'' AS uom, ")
            .'SUM(x.oq) AS oq, SUM(x.rq) AS rq, SUM(x.ov) AS ov, SUM(x.rv) AS rv')
            ->groupByRaw($group === 'month' ? 'gkey, glabel' : $key.', '.$label.', '.$groupBy.($group === 'item' ? ', u.name' : ''));

        $order = match (true) {
            $group === 'month' => 'gkey ASC',
            $money => 'SUM(x.ov) - SUM(x.rv) DESC',
            default => 'SUM(x.oq) - SUM(x.rq) DESC',
        };
        $q->orderByRaw($order);
        if ($limit) {
            $q->limit($limit);
        }

        return $q->get()->map(function ($r) use ($money) {
            $row = [
                'key' => (string) $r->gkey,
                'label' => (string) $r->glabel,
                'uom' => (string) $r->uom,
                'outward_qty' => bcadd((string) $r->oq, '0', 2),
                'return_qty' => bcadd((string) $r->rq, '0', 2),
                'net_qty' => bcsub((string) $r->oq, (string) $r->rq, 2),
            ];
            if ($money) {
                $row += [
                    'outward_value' => bcadd((string) $r->ov, '0', 2),
                    'return_value' => bcadd((string) $r->rv, '0', 2),
                    'net_value' => bcsub((string) $r->ov, (string) $r->rv, 2),
                ];
            }

            return $row;
        });
    }

    /** Quantity per UOM for each department, so quantities are never added across UOMs. @return array<string, string> department label => "Nos 12 · Mtr 5" */
    public function departmentQuantityText(AnalyticsFilters $f): array
    {
        $rows = $this->base($f)->selectRaw('dep.name AS dept, u.name AS uom, SUM(x.oq) - SUM(x.rq) AS q')
            ->groupBy('dep.name', 'u.name')->orderBy('dep.name')->orderBy('u.name')->get();

        return $rows->groupBy('dept')->map(fn ($g) => $g->filter(fn ($r) => (float) $r->q != 0.0)
            ->map(fn ($r) => $r->uom.' '.rtrim(rtrim(number_format((float) $r->q, 2, '.', ','), '0'), '.'))->implode(' · '))->all();
    }

    /** UOMs with consumption in the filtered set, most active first. @return array<int, string> uom id => name */
    public function uomOptions(AnalyticsFilters $f): array
    {
        return $this->base($f->withUom(null))->selectRaw('u.id AS id, u.name AS name, COUNT(*) AS n')
            ->groupBy('u.id', 'u.name')->orderByDesc('n')->orderBy('u.name')->pluck('name', 'id')->all();
    }

    /** @return array{vouchers: int, departments: int, items: int, outward_value?: string, return_value?: string, net_value?: string} */
    public function kpis(AnalyticsFilters $f): array
    {
        $t = $this->base($f)->selectRaw('COUNT(DISTINCT x.department_id) AS depts, COUNT(DISTINCT x.item_id) AS items, SUM(x.ov) AS ov, SUM(x.rv) AS rv, SUM(x.oq) AS oq')->first();

        [$from, $to] = $f->dateRange();
        $vouchers = DB::table('outward_vouchers')->where('status', 'posted')
            ->when($from, fn ($q, $v) => $q->where('transaction_date', '>=', $v))
            ->when($to, fn ($q, $v) => $q->where('transaction_date', '<=', $v))
            ->when($f->departmentId, fn ($q, $v) => $q->where('department_id', $v))
            ->count();

        $out = ['vouchers' => $vouchers, 'departments' => (int) $t->depts, 'items' => (int) $t->items];
        if ($this->isAdmin()) {
            $out += [
                'outward_value' => bcadd((string) $t->ov, '0', 2),
                'return_value' => bcadd((string) $t->rv, '0', 2),
                'net_value' => bcsub((string) $t->ov, (string) $t->rv, 2),
            ];
        }

        return $out;
    }

    /** Sortable columns of the detail table (key => SQL expression). Value columns exist for Admin only. */
    public function detailColumns(): array
    {
        $cols = [
            'department' => 'dep.name',
            'machine' => "COALESCE(m.name, '".ConsumptionReport::NOT_SPECIFIED."')",
            'item' => "CONCAT(i.code, ' – ', i.name)",
            'category' => 'c.name',
            'uom' => 'u.name',
            'outward_qty' => 'SUM(x.oq)',
            'return_qty' => 'SUM(x.rq)',
            'net_qty' => 'SUM(x.oq) - SUM(x.rq)',
        ];
        if ($this->isAdmin()) {
            $cols += ['outward_value' => 'SUM(x.ov)', 'return_value' => 'SUM(x.rv)', 'net_value' => 'SUM(x.ov) - SUM(x.rv)'];
        }

        return $cols;
    }

    /** Department x Machine x Item rows behind the charts (same filters). */
    public function detailQuery(AnalyticsFilters $f, ?string $search = null, ?string $sort = null, string $dir = 'asc'): Builder
    {
        $cols = $this->detailColumns();
        $q = $this->base($f);

        foreach ($cols as $key => $expr) {
            $q->selectRaw("{$expr} AS `{$key}`");
        }
        $q->groupByRaw('x.department_id, x.machine_id, x.item_id, dep.name, m.name, i.code, i.name, c.name, u.name');

        if ($search !== null && trim($search) !== '') {
            $term = '%'.strtr(trim($search), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $q->where(function ($w) use ($term) {
                foreach (['dep.name', 'm.name', 'i.name', 'i.code', 'c.name'] as $col) {
                    $w->orWhereRaw("{$col} LIKE ? ESCAPE '!'", [$term]);
                }
            });
        }

        isset($cols[$sort])
            ? $q->orderByRaw("`{$sort}` ".(strtolower($dir) === 'desc' ? 'DESC' : 'ASC'))
            : $q->orderByRaw($this->isAdmin() ? '`net_value` DESC' : '`net_qty` DESC');

        return $q;
    }
}
