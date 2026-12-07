<?php

namespace App\Livewire;

use App\Enums\ApprovalStatus;
use App\Models\InwardTransaction;
use App\Models\OutwardVoucher;
use App\Models\StockMovement;
use App\Services\Analytics\AnalyticsFilters;
use App\Services\Analytics\ConsumptionAnalytics;
use App\Services\DashboardData;
use App\Support\FinancialYear;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Dashboard: only what matters for the day. Admin sees stock value, items below minimum, pending approvals, this month's
 * Inward against Outward, top consumption by Department and recent stock movements. A Stores Operator sees the same
 * without any money (voucher counts and quantities instead; no approval queue).
 */
#[Layout('layouts.app', ['crumbs' => [['Dashboard']]])]
#[Title('Dashboard')]
class Home extends Component
{
    /** month | fy: the period of the department chart. */
    #[Url(as: 'period', history: true)]
    public string $period = 'month';

    public function render(): View
    {
        $user = Auth::user();
        $admin = $user->isAdmin();
        $period = $this->period === 'fy' ? 'fy' : 'month';

        $today = CarbonImmutable::today();
        [$from, $to] = $period === 'fy' ? FinancialYear::range(FinancialYear::current()) : [$today->startOfMonth()->toDateString(), $today->endOfMonth()->toDateString()];

        // Top consumption by department. Admin: value. Everyone else: quantity in the most active UOM (never summed across UOMs).
        $consumption = new ConsumptionAnalytics($user);
        $filters = AnalyticsFilters::fromArray([])->withRange($from, $to);
        $uomName = '';
        if (! $admin) {
            $options = $consumption->uomOptions($filters);
            $uomId = array_key_first($options);
            $uomName = $uomId ? $options[$uomId] : '';
            $filters = $filters->withUom($uomId);
        }
        $key = $admin ? 'net_value' : 'net_qty';
        $departments = $consumption->grouped('department', $filters)->filter(fn ($r) => (float) $r[$key] != 0.0)->sortByDesc(fn ($r) => (float) $r[$key])->take(8)->values();

        // Recent movements: an explicit column list for non-admins, so cost and value never leave the database.
        $movements = StockMovement::query()->with(['item:id,code,name', 'source'])
            ->when(! $admin, fn ($q) => $q->select(['id', 'item_id', 'movement_type', 'source_type', 'source_id', 'transaction_date', 'quantity_in', 'quantity_out']))
            ->latest('id')->limit(8)->get();

        $pending = $admin ? DashboardData::pendingForAdmin($user) : null;

        $lowStock = DashboardData::lowStockQuery()->with(['uom:id,name', 'balance:item_id,quantity'])
            ->orderByRaw('COALESCE((SELECT quantity FROM item_balances WHERE item_balances.item_id = items.id), 0) / items.min_stock ASC')
            ->limit(6)->get(['items.id', 'items.code', 'items.name', 'items.min_stock', 'items.uom_id']);

        return view('livewire.home', [
            'admin' => $admin,
            'itemCount' => DashboardData::itemCount(),
            'lowCount' => DashboardData::lowStockCount(),
            'stockValue' => $admin ? DashboardData::stockValuation($user) : null,
            'flow' => DashboardData::monthFlow($user),
            'pending' => $pending,
            'pendingTotal' => $pending ? array_sum($pending) : 0,
            'pendingNames' => $admin ? DashboardData::pendingRecordsForAdmin($user, 3) : null,
            'pendingStatus' => ApprovalStatus::PendingApproval->value,
            'mySubmissions' => $admin ? collect() : DashboardData::mySubmissions($user),
            'lowStock' => $lowStock,
            'period' => $period,
            'periodLabel' => $period === 'fy' ? FinancialYear::label(FinancialYear::current()) : $today->format('F Y'),
            'deptLabels' => $departments->pluck('label')->all(),
            'deptData' => $departments->map(fn ($r) => (float) $r[$key])->all(),
            'uomName' => $uomName,
            'movements' => $movements,
            'canInward' => $user->can('create', InwardTransaction::class),
            'canOutward' => $user->can('create', OutwardVoucher::class),
            'monthName' => $today->format('F'),
        ]);
    }
}
