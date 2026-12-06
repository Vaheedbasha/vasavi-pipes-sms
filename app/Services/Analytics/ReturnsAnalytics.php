<?php

namespace App\Services\Analytics;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Department Returns (posted; accepted vs rejected) and Supplier Returns (posted = physically dispatched).
 * Rejected quantity never restocks and carries no value. Values are Admin-only; quantities stay per UOM.
 */
class ReturnsAnalytics
{
    public function __construct(private readonly User $user) {}

    public function isAdmin(): bool
    {
        return $this->user->isAdmin();
    }

    private function dept(AnalyticsFilters $f): Builder
    {
        [$from, $to] = $f->dateRange();

        return DB::table('department_return_lines as rl')
            ->join('department_returns as r', 'r.id', '=', 'rl.department_return_id')
            ->join('outward_lines as l', 'l.id', '=', 'rl.outward_line_id')
            ->join('departments as d', 'd.id', '=', 'r.department_id')
            ->join('items as i', 'i.id', '=', 'rl.item_id')
            ->where('r.status', 'posted')
            ->when($from, fn ($q, $v) => $q->where('r.transaction_date', '>=', $v))
            ->when($to, fn ($q, $v) => $q->where('r.transaction_date', '<=', $v))
            ->when($f->departmentId, fn ($q, $v) => $q->where('r.department_id', $v))
            ->when($f->categoryId, fn ($q, $v) => $q->where('i.category_id', $v))
            ->when($f->itemId, fn ($q, $v) => $q->where('rl.item_id', $v))
            ->when($f->uomId, fn ($q, $v) => $q->where('i.uom_id', $v))
            ->when($f->machine === 'none', fn ($q) => $q->whereNull('l.machine_id'))
            ->when($f->machine && $f->machine !== 'none', fn ($q) => $q->where('l.machine_id', (int) $f->machine));
    }

    private function supplier(AnalyticsFilters $f): Builder
    {
        [$from, $to] = $f->dateRange();

        return DB::table('supplier_return_lines as srl')
            ->join('supplier_returns as sr', 'sr.id', '=', 'srl.supplier_return_id')
            ->join('suppliers as s', 's.id', '=', 'sr.supplier_id')
            ->join('items as i', 'i.id', '=', 'srl.item_id')
            ->where('sr.status', 'posted')
            ->when($from, fn ($q, $v) => $q->where('sr.dispatch_date', '>=', $v))
            ->when($to, fn ($q, $v) => $q->where('sr.dispatch_date', '<=', $v))
            ->when($f->supplierId, fn ($q, $v) => $q->where('sr.supplier_id', $v))
            ->when($f->categoryId, fn ($q, $v) => $q->where('i.category_id', $v))
            ->when($f->itemId, fn ($q, $v) => $q->where('srl.item_id', $v))
            ->when($f->uomId, fn ($q, $v) => $q->where('i.uom_id', $v));
    }

    private function money(string $col): string
    {
        return $this->isAdmin() ? $col : '0';
    }

    /** Accepted / rejected quantity (and accepted value) per Department. @return Collection<int, array<string, mixed>> */
    public function departmentReturns(AnalyticsFilters $f): Collection
    {
        return $this->dept($f)->selectRaw('d.name AS label, SUM(rl.received_quantity) AS rec, SUM(rl.accepted_quantity) AS acc, SUM(rl.rejected_quantity) AS rej, SUM('.$this->money('rl.return_value').') AS v')
            ->groupBy('d.name')->orderByRaw($this->isAdmin() ? 'SUM(rl.return_value) DESC' : 'SUM(rl.accepted_quantity) DESC')->get()
            ->map(fn ($r) => [
                'label' => $r->label,
                'received' => bcadd((string) $r->rec, '0', 2),
                'accepted' => bcadd((string) $r->acc, '0', 2),
                'rejected' => bcadd((string) $r->rej, '0', 2),
            ] + ($this->isAdmin() ? ['value' => bcadd((string) $r->v, '0', 2)] : []));
    }

    /** @return Collection<int, array<string, mixed>> */
    public function supplierReturns(AnalyticsFilters $f): Collection
    {
        return $this->supplier($f)->selectRaw('s.name AS label, SUM(srl.quantity) AS q, SUM('.$this->money('srl.return_value').') AS v')
            ->groupBy('s.name')->orderByRaw($this->isAdmin() ? 'SUM(srl.return_value) DESC' : 'SUM(srl.quantity) DESC')->get()
            ->map(fn ($r) => ['label' => $r->label, 'quantity' => bcadd((string) $r->q, '0', 2)] + ($this->isAdmin() ? ['value' => bcadd((string) $r->v, '0', 2)] : []));
    }

    /**
     * Month-by-month: Department returns (accepted) and Supplier returns, value for Admin else quantity.
     *
     * @return array<string, array{department: string, supplier: string}> keyed by Y-m
     */
    public function monthly(AnalyticsFilters $f): array
    {
        $col = $this->isAdmin() ? ['rl.return_value', 'srl.return_value'] : ['rl.accepted_quantity', 'srl.quantity'];
        $dept = $this->dept($f)->selectRaw("DATE_FORMAT(r.transaction_date, '%Y-%m') AS m, SUM({$col[0]}) AS v")->groupBy('m')->pluck('v', 'm');
        $sup = $this->supplier($f)->selectRaw("DATE_FORMAT(sr.dispatch_date, '%Y-%m') AS m, SUM({$col[1]}) AS v")->groupBy('m')->pluck('v', 'm');

        $out = [];
        foreach ($dept->keys()->merge($sup->keys())->unique()->sort() as $m) {
            $out[$m] = ['department' => bcadd((string) ($dept[$m] ?? 0), '0', 2), 'supplier' => bcadd((string) ($sup[$m] ?? 0), '0', 2)];
        }

        return $out;
    }

    /** @return array<int, string> uom id => name, most active first */
    public function uomOptions(AnalyticsFilters $f): array
    {
        return $this->dept($f->withUom(null))->join('uoms as u', 'u.id', '=', 'i.uom_id')->selectRaw('u.id AS id, u.name AS name, COUNT(*) AS n')->groupBy('u.id', 'u.name')
            ->orderByDesc('n')->orderBy('u.name')->pluck('name', 'id')->all();
    }

    /** @return array{dept_returns: int, supplier_returns: int, accepted_value?: string, supplier_value?: string} */
    public function kpis(AnalyticsFilters $f): array
    {
        $d = $this->dept($f)->selectRaw('COUNT(DISTINCT r.id) AS n, SUM('.$this->money('rl.return_value').') AS v')->first();
        $s = $this->supplier($f)->selectRaw('COUNT(DISTINCT sr.id) AS n, SUM('.$this->money('srl.return_value').') AS v')->first();

        return ['dept_returns' => (int) $d->n, 'supplier_returns' => (int) $s->n]
            + ($this->isAdmin() ? ['accepted_value' => bcadd((string) $d->v, '0', 2), 'supplier_value' => bcadd((string) $s->v, '0', 2)] : []);
    }
}
