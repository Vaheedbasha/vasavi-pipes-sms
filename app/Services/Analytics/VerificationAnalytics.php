<?php

namespace App\Services\Analytics;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Physical Stock Verification analytics. Only POSTED (Admin-approved) verifications are read, because only
 * those changed stock. Shortage = negative variance, excess = positive. Adjustment values are Admin-only
 * (constant 0 in SQL otherwise) and quantities stay per UOM. These adjustments are never Department consumption.
 */
class VerificationAnalytics
{
    public function __construct(private readonly User $user) {}

    public function isAdmin(): bool
    {
        return $this->user->isAdmin();
    }

    private function base(AnalyticsFilters $f): Builder
    {
        [$from, $to] = $f->dateRange();

        return DB::table('stock_verification_lines as l')
            ->join('stock_verifications as v', 'v.id', '=', 'l.stock_verification_id')
            ->join('items as i', 'i.id', '=', 'l.item_id')
            ->join('categories as c', 'c.id', '=', 'i.category_id')
            ->join('uoms as u', 'u.id', '=', 'l.uom_id')
            ->where('v.status', 'posted')
            ->when($from, fn ($q, $v) => $q->where('v.count_date', '>=', $v))
            ->when($to, fn ($q, $v) => $q->where('v.count_date', '<=', $v))
            ->when($f->categoryId, fn ($q, $v) => $q->where('i.category_id', $v))
            ->when($f->itemId, fn ($q, $v) => $q->where('l.item_id', $v))
            ->when($f->uomId, fn ($q, $v) => $q->where('l.uom_id', $v));
    }

    private function adj(): string
    {
        return $this->isAdmin() ? 'COALESCE(l.adjustment_value, 0)' : '0';
    }

    /** @return array<string, mixed> */
    public function kpis(AnalyticsFilters $f): array
    {
        $r = $this->base($f)->selectRaw(
            'COUNT(DISTINCT v.id) AS verifications, COUNT(*) AS counted, '
            .'SUM(CASE WHEN l.variance <> 0 THEN 1 ELSE 0 END) AS diff, '
            .'SUM(CASE WHEN l.variance < 0 THEN 1 ELSE 0 END) AS shortage, '
            .'SUM(CASE WHEN l.variance > 0 THEN 1 ELSE 0 END) AS excess, '
            .'SUM(CASE WHEN l.variance < 0 THEN '.$this->adj().' ELSE 0 END) AS shortage_value, '
            .'SUM(CASE WHEN l.variance > 0 THEN '.$this->adj().' ELSE 0 END) AS excess_value'
        )->first();

        $counted = (int) $r->counted;
        $out = [
            'verifications' => (int) $r->verifications,
            'counted' => $counted,
            'discrepancies' => (int) $r->diff,
            'shortage_lines' => (int) $r->shortage,
            'excess_lines' => (int) $r->excess,
            'accuracy' => $counted > 0 ? round(($counted - (int) $r->diff) / $counted * 100, 1) : null,
        ];
        if ($this->isAdmin()) {
            $short = bcmul((string) $r->shortage_value, '-1', 2); // shown as a positive loss
            $out += ['shortage_value' => $short, 'excess_value' => bcadd((string) $r->excess_value, '0', 2), 'net_value' => bcadd((string) $r->shortage_value, (string) $r->excess_value, 2)];
        }

        return $out;
    }

    /** @return Collection<int, array<string, mixed>> shortage/excess magnitudes per category */
    public function byCategory(AnalyticsFilters $f): Collection
    {
        return $this->base($f)->where('l.variance', '<>', 0)->selectRaw(
            'c.name AS label, '
            .'SUM(CASE WHEN l.variance < 0 THEN -l.variance ELSE 0 END) AS sq, SUM(CASE WHEN l.variance > 0 THEN l.variance ELSE 0 END) AS eq, '
            .'SUM(CASE WHEN l.variance < 0 THEN -'.$this->adj().' ELSE 0 END) AS sv, SUM(CASE WHEN l.variance > 0 THEN '.$this->adj().' ELSE 0 END) AS ev'
        )->groupBy('c.name')->orderBy('c.name')->get()->map(fn ($r) => [
            'label' => $r->label,
            'shortage_qty' => bcadd((string) $r->sq, '0', 2),
            'excess_qty' => bcadd((string) $r->eq, '0', 2),
        ] + ($this->isAdmin() ? ['shortage_value' => bcadd((string) $r->sv, '0', 2), 'excess_value' => bcadd((string) $r->ev, '0', 2)] : []));
    }

    /** Items with the largest discrepancy (by absolute value for Admin, absolute quantity otherwise). @return Collection<int, array<string, mixed>> */
    public function topItems(AnalyticsFilters $f, int $limit = 10): Collection
    {
        $q = $this->base($f)->where('l.variance', '<>', 0)->selectRaw(
            "CONCAT(i.code, ' – ', i.name) AS label, u.name AS uom, SUM(l.variance) AS var, SUM(".$this->adj().') AS adj, COUNT(*) AS n'
        )->groupBy('i.id', 'i.code', 'i.name', 'u.name');

        $q->orderByRaw($this->isAdmin() ? 'ABS(SUM(COALESCE(l.adjustment_value, 0))) DESC' : 'ABS(SUM(l.variance)) DESC')->limit($limit);

        return $q->get()->map(fn ($r) => [
            'label' => $r->label,
            'uom' => $r->uom,
            'variance' => bcadd((string) $r->var, '0', 2),
            'counts' => (int) $r->n,
        ] + ($this->isAdmin() ? ['adjustment' => bcadd((string) $r->adj, '0', 2)] : []));
    }

    /** Shortage and excess per month of count date. @return array<string, array{shortage: string, excess: string}> */
    public function monthly(AnalyticsFilters $f): array
    {
        $short = $this->isAdmin() ? '-COALESCE(l.adjustment_value, 0)' : '-l.variance';
        $exc = $this->isAdmin() ? 'COALESCE(l.adjustment_value, 0)' : 'l.variance';

        $rows = $this->base($f)->where('l.variance', '<>', 0)->selectRaw(
            "DATE_FORMAT(v.count_date, '%Y-%m') AS m, SUM(CASE WHEN l.variance < 0 THEN {$short} ELSE 0 END) AS s, SUM(CASE WHEN l.variance > 0 THEN {$exc} ELSE 0 END) AS e"
        )->groupBy('m')->orderBy('m')->get();

        $out = [];
        foreach ($rows as $r) {
            $out[$r->m] = ['shortage' => bcadd((string) $r->s, '0', 2), 'excess' => bcadd((string) $r->e, '0', 2)];
        }

        return $out;
    }

    /** @return array<int, string> uom id => name, most active first */
    public function uomOptions(AnalyticsFilters $f): array
    {
        return $this->base($f->withUom(null))->where('l.variance', '<>', 0)->selectRaw('u.id AS id, u.name AS name, COUNT(*) AS n')->groupBy('u.id', 'u.name')
            ->orderByDesc('n')->orderBy('u.name')->pluck('name', 'id')->all();
    }
}
