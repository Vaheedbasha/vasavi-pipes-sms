<?php

namespace App\Services\Analytics;

use App\Models\User;
use App\Support\FinancialYear;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Posted Inward analytics. Line totals are read for Admin only; quantities stay per UOM. */
class InwardAnalytics
{
    public function __construct(private readonly User $user) {}

    public function seesMoney(): bool
    {
        return $this->user->canSeeMoney();
    }

    private function base(AnalyticsFilters $f): Builder
    {
        $q = DB::table('inward_lines as l')
            ->join('inward_transactions as t', 't.id', '=', 'l.inward_transaction_id')
            ->join('suppliers as s', 's.id', '=', 't.supplier_id')
            ->join('items as i', 'i.id', '=', 'l.item_id')
            ->join('categories as c', 'c.id', '=', 'i.category_id')
            ->join('uoms as u', 'u.id', '=', 'l.uom_id')
            ->where('t.status', 'posted');

        [$from, $to] = $f->dateRange();

        return $q->when($from, fn ($q, $v) => $q->where('t.transaction_date', '>=', $v))
            ->when($to, fn ($q, $v) => $q->where('t.transaction_date', '<=', $v))
            ->when($f->supplierId, fn ($q, $v) => $q->where('t.supplier_id', $v))
            ->when($f->categoryId, fn ($q, $v) => $q->where('i.category_id', $v))
            ->when($f->itemId, fn ($q, $v) => $q->where('l.item_id', $v))
            ->when($f->uomId, fn ($q, $v) => $q->where('l.uom_id', $v));
    }

    private function total(): string
    {
        return $this->seesMoney() ? 'l.line_total' : '0';
    }

    /** @return Collection<int, array{key: string, label: string, uom: string, quantity: string, value?: string}> */
    public function grouped(string $group, AnalyticsFilters $f, ?int $limit = null): Collection
    {
        $shift = FinancialYear::startMonth() - 1;
        [$key, $label, $by] = match ($group) {
            'supplier' => ['s.id', 's.name', 's.id, s.name'],
            'item' => ['i.id', "CONCAT(i.code, ' – ', i.name)", 'i.id, i.code, i.name'],
            'category' => ['c.id', 'c.name', 'c.id, c.name'],
            'month' => ["DATE_FORMAT(t.transaction_date, '%Y-%m')", "DATE_FORMAT(t.transaction_date, '%Y-%m')", 'gkey, glabel'],
            'fy' => ["YEAR(DATE_SUB(t.transaction_date, INTERVAL {$shift} MONTH))", "YEAR(DATE_SUB(t.transaction_date, INTERVAL {$shift} MONTH))", 'gkey, glabel'],
            default => throw new InvalidArgumentException('Unknown grouping.'),
        };

        $q = $this->base($f)->selectRaw("{$key} AS gkey, {$label} AS glabel, ".($group === 'item' ? 'u.name AS uom, ' : "'' AS uom, ").'SUM(l.quantity) AS qty, SUM('.$this->total().') AS v, COUNT(DISTINCT t.id) AS vouchers')
            ->groupByRaw($by.($group === 'item' ? ', u.name' : ''));

        $q->orderByRaw(in_array($group, ['month', 'fy'], true) ? 'gkey ASC' : ($this->seesMoney() ? 'SUM(l.line_total) DESC' : 'SUM(l.quantity) DESC'));
        if ($limit) {
            $q->limit($limit);
        }

        return $q->get()->map(fn ($r) => [
            'key' => (string) $r->gkey,
            'label' => (string) $r->glabel,
            'uom' => (string) $r->uom,
            'quantity' => bcadd((string) $r->qty, '0', 2),
            'vouchers' => (int) $r->vouchers,
        ] + ($this->seesMoney() ? ['value' => bcadd((string) $r->v, '0', 2)] : []));
    }

    /** @return array<int, string> uom id => name, most active first */
    public function uomOptions(AnalyticsFilters $f): array
    {
        return $this->base($f->withUom(null))->selectRaw('u.id AS id, u.name AS name, COUNT(*) AS n')->groupBy('u.id', 'u.name')
            ->orderByDesc('n')->orderBy('u.name')->pluck('name', 'id')->all();
    }

    /** @return array{vouchers: int, suppliers: int, items: int, value?: string} */
    public function kpis(AnalyticsFilters $f): array
    {
        $r = $this->base($f)->selectRaw('COUNT(DISTINCT t.id) AS vouchers, COUNT(DISTINCT t.supplier_id) AS suppliers, COUNT(DISTINCT l.item_id) AS items, SUM('.$this->total().') AS v')->first();

        return ['vouchers' => (int) $r->vouchers, 'suppliers' => (int) $r->suppliers, 'items' => (int) $r->items]
            + ($this->seesMoney() ? ['value' => bcadd((string) $r->v, '0', 2)] : []);
    }
}
