<?php

namespace App\Livewire;

use App\Enums\ApprovalStatus;
use App\Models\InwardTransaction;
use App\Models\OutwardVoucher;
use App\Models\StockMovement;
use App\Services\Analytics\AnalyticsFilters;
use App\Services\Analytics\ConsumptionAnalytics;
use App\Services\AnalyticsExporter;
use App\Services\DashboardData;
use App\Support\FinancialYear;
use App\Support\Navigation;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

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

    public function mount(): void
    {
        $user = Auth::user();
        if ($user->hasPermission('dashboard.view')) {
            return;
        }

        // No dashboard for this role: go to the first screen the role can open.
        $first = collect(Navigation::flat($user))->first();
        abort_if($first === null, 403, 'Your role has no screens yet. Ask an Admin to give it some access.');
        $this->redirect($first['url'], navigate: true);
    }

    /** The dashboard's charts and figures as plain data, for the screen and for the PDF. @return array<string, mixed> */
    private function figures(): array
    {
        $user = Auth::user();
        $admin = $user->canSeeMoney(); // sees money (named for the view)
        $isAdmin = $user->isAdmin();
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
        $departments = $consumption->grouped('department', $filters)->filter(fn ($r) => (float) $r[$key] != 0.0)->sortByDesc(fn ($r) => (float) $r[$key])->values();

        // Recent movements: an explicit column list for non-admins, so cost and value never leave the database.
        $movements = StockMovement::query()->with(['item:id,code,name', 'source'])
            ->when(! $admin, fn ($q) => $q->select(['id', 'item_id', 'movement_type', 'source_type', 'source_id', 'transaction_date', 'quantity_in', 'quantity_out']))
            ->latest('id')->limit(8)->get();

        $pending = $isAdmin ? DashboardData::pendingForAdmin($user) : null;

        $lowStock = DashboardData::lowStockQuery()->with(['uom:id,name', 'balance:item_id,quantity'])
            ->orderByRaw('COALESCE((SELECT quantity FROM item_balances WHERE item_balances.item_id = items.id), 0) / items.min_stock ASC')
            ->limit(6)->get(['items.id', 'items.code', 'items.name', 'items.min_stock', 'items.uom_id']);

        // Every figure leads somewhere: the matching report, already filtered to what was clicked.
        $range = ['from' => $from, 'to' => $to];
        $monthRange = ['from' => $today->startOfMonth()->toDateString(), 'to' => $today->endOfMonth()->toDateString()];

        return [
            'admin' => $admin,
            'isAdmin' => $isAdmin,
            'itemCount' => DashboardData::itemCount(),
            'lowCount' => DashboardData::lowStockCount(),
            'stockValue' => $admin ? DashboardData::stockValuation($user) : null,
            'flow' => DashboardData::monthFlow($user),
            'pending' => $pending,
            'pendingTotal' => $pending ? array_sum($pending) : 0,
            'pendingNames' => $isAdmin ? DashboardData::pendingRecordsForAdmin($user, 3) : null,
            'pendingStatus' => ApprovalStatus::PendingApproval->value,
            'mySubmissions' => $isAdmin ? collect() : DashboardData::mySubmissions($user),
            'lowStock' => $lowStock,
            'period' => $period,
            'periodLabel' => $period === 'fy' ? FinancialYear::label(FinancialYear::current()) : $today->format('F Y'),
            'deptLabels' => $departments->pluck('label')->all(),
            'deptData' => $departments->map(fn ($r) => (float) $r[$key])->all(),
            'deptLinks' => $departments->map(fn ($r) => route('sms.reports.consumption', ['filters' => ['department' => $r['key']] + $range]))->all(),
            'deptReport' => route('sms.reports.consumption', ['filters' => $range]),
            'stockReport' => route('sms.reports.stock'),
            'inwardReport' => route('sms.reports.inward', ['filters' => $monthRange]),
            'outwardReport' => route('sms.reports.consumption', ['filters' => $monthRange]),
            'uomName' => $uomName,
            'movements' => $movements,
            'canInward' => $user->can('create', InwardTransaction::class),
            'canOutward' => $user->can('create', OutwardVoucher::class),
            'monthName' => $today->format('F'),
        ];
    }

    public function render(): View
    {
        return view('livewire.home', $this->figures());
    }

    /**
     * The dashboard as a PDF: the headline figures and both charts (pictures captured in the browser, with their data
     * tables beneath). Built for the signed-in user, so a Stores Operator's file holds quantities and counts, never money.
     *
     * @param  array<string, string>  $images  chart title => PNG data URL
     */
    public function exportPdf(array $images = []): StreamedResponse
    {
        Gate::authorize('reports.export');
        $user = Auth::user();
        $d = $this->figures();
        $admin = $d['admin'];
        $period = $d['periodLabel'];
        $money = fn ($v) => '₹'.number_format((float) $v, 2);
        $noun = $admin ? 'value' : 'vouchers';

        $kpis = [
            $admin
                ? ['label' => 'Stock value', 'value' => $money($d['stockValue']), 'note' => 'At weighted average cost']
                : ['label' => 'Active items', 'value' => number_format($d['itemCount']), 'note' => 'Approved and in use'],
            ['label' => 'Items below minimum', 'value' => number_format($d['lowCount']), 'note' => $d['lowCount'] > 0 ? 'Needs reordering' : 'All items are above minimum'],
            ['label' => 'Inward in '.$d['monthName'], 'value' => $admin ? $money($d['flow']['inward_total']) : number_format($d['flow']['inward_total']).' '.Str::plural('voucher', (int) $d['flow']['inward_total']), 'note' => 'Posted inward'],
            ['label' => 'Outward in '.$d['monthName'], 'value' => $admin ? $money($d['flow']['outward_total']) : number_format($d['flow']['outward_total']).' '.Str::plural('voucher', (int) $d['flow']['outward_total']), 'note' => 'Posted outward'],
        ];

        $charts = [[
            'key' => 'flow', 'title' => 'Inward vs Outward, '.$d['monthName'], 'description' => ucfirst($noun).' by week of the month', 'scope' => 'Period: '.$d['monthName'],
            'type' => 'bar', 'labels' => $d['flow']['weeks'], 'format' => $admin ? 'currency' : 'integer', 'horizontal' => false, 'colors' => null, 'links' => null,
            'datasets' => [
                ['label' => $admin ? 'Inward value' : 'Inward vouchers', 'data' => $d['flow']['inward'], 'color' => 3],
                ['label' => $admin ? 'Outward value' : 'Outward vouchers', 'data' => $d['flow']['outward'], 'color' => 2],
            ],
        ]];
        if ($d['deptLabels'] !== []) {
            $charts[] = [
                'key' => 'departments', 'title' => 'Consumption by department, '.$period,
                'description' => $admin ? 'Value issued by every department' : 'Quantity issued by every department'.($d['uomName'] ? ' in '.$d['uomName'] : ''), 'scope' => 'Period: '.$period,
                'type' => 'bar', 'labels' => $d['deptLabels'], 'format' => $admin ? 'currency' : 'number', 'horizontal' => true, 'colors' => null, 'links' => null,
                'datasets' => [['label' => $admin ? 'Consumption value' : 'Quantity', 'data' => $d['deptData'], 'color' => 1]],
            ];
        }

        $file = AnalyticsExporter::exportData(['title' => 'Dashboard', 'filters' => 'Stock position today · '.$d['monthName'].' movement · consumption for '.$period, 'kpis' => $kpis, 'charts' => $charts], $user, 'pdf', $images);

        return response()->streamDownload(fn () => print ($file['content']), $file['filename'], ['Content-Type' => $file['mime']]);
    }
}
