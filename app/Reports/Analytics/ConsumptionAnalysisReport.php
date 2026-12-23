<?php

namespace App\Reports\Analytics;

use App\Models\User;
use App\Services\Analytics\AnalyticsFilters;
use App\Services\Analytics\ConsumptionAnalytics;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

/** Consumption Analysis: what departments, machines and items consumed (posted Outward). Admin sees value; others quantity. */
class ConsumptionAnalysisReport extends AnalyticsReport
{
    public function key(): string
    {
        return 'consumption';
    }

    public function title(): string
    {
        return 'Consumption Analysis';
    }

    public function description(): string
    {
        return 'What each department, machine, item and category has consumed. Consumption is the value of posted Outward vouchers.';
    }

    public function filterKeys(): array
    {
        return ['fy', 'from', 'to', 'department', 'machine', 'category', 'item', 'uom'];
    }

    public function kpis(User $user, AnalyticsFilters $f): array
    {
        $k = (new ConsumptionAnalytics($user))->kpis($f);

        if ($user->canSeeMoney()) {
            return [
                ['label' => 'Consumption (Outward value)', 'value' => $this->money($k['net_value']), 'note' => $f->describe()],
                ['label' => 'Outward vouchers', 'value' => (string) $k['vouchers'], 'note' => $k['departments'].' '.Str::plural('department', $k['departments']).' · '.$k['items'].' '.Str::plural('item', $k['items'])],
                ['label' => 'Departments served', 'value' => (string) $k['departments'], 'note' => 'With consumption in the period'],
                ['label' => 'Items issued', 'value' => (string) $k['items'], 'note' => 'Distinct items'],
            ];
        }

        return [
            ['label' => 'Outward vouchers', 'value' => (string) $k['vouchers'], 'note' => $f->describe()],
            ['label' => 'Departments served', 'value' => (string) $k['departments'], 'note' => 'With consumption in the period'],
            ['label' => 'Items issued', 'value' => (string) $k['items'], 'note' => 'Distinct items'],
        ];
    }

    public function charts(User $user, AnalyticsFilters $f): array
    {
        $admin = $user->canSeeMoney();
        $svc = new ConsumptionAnalytics($user);
        [$uomId, $uom] = $this->quantityUom($svc->uomOptions($f), $f);
        $mf = $admin ? $f : $f->withUom($uomId);
        $key = $admin ? 'net_value' : 'net_qty';
        $suffix = ! $admin && $uom ? " — in {$uom}" : '';
        $noun = $admin ? 'Value' : 'Quantity';
        $label = $admin ? 'Net value' : 'Quantity';
        $format = $admin ? 'currency' : 'number';
        $charts = [];

        // Bars: departments.
        if (! $f->departmentId) {
            if ($admin) {
                $dept = $svc->grouped('department', $f);
                $qty = $svc->departmentQuantityText($f);
                $charts[] = $this->chart('department-value', 'Department-wise Consumption Value', 'Net consumption value per department', 'bar',
                    $dept->pluck('label')->all(), [[
                        'label' => 'Net consumption',
                        'data' => $dept->map(fn ($r) => (float) $r['net_value'])->all(),
                        'extra' => $dept->map(fn ($r) => 'Quantity: '.($qty[$r['label']] ?? '—'))->all(),
                        'color' => 1,
                    ]], ['format' => 'currency']);
            }

            $rows = $svc->grouped('department', $f->withUom($uomId))->filter(fn ($r) => (float) $r['net_qty'] != 0.0)->sortByDesc(fn ($r) => (float) $r['net_qty'])->values();
            $charts[] = $this->chart('department-quantity', 'Department-wise Consumption Quantity', $uom ? "Net quantity consumed in {$uom}" : 'Net quantity consumed', 'bar',
                $rows->pluck('label')->all(), [['label' => 'Quantity', 'data' => $rows->map(fn ($r) => (float) $r['net_qty'])->all(), 'extra' => $rows->map(fn ($r) => 'Issued '.$r['outward_qty'])->all(), 'color' => 1]]);
        }

        if ($f->machine === null) {
            $rows = $svc->grouped('machine', $mf)->filter(fn ($r) => (float) $r[$key] != 0.0);
            $charts[] = $this->chart('machines', "Machine-wise Consumption {$noun}", 'Every Department / Machine combination with consumption'.$suffix, 'bar',
                $rows->pluck('label')->all(), [['label' => $label, 'data' => $rows->map(fn ($r) => (float) $r[$key])->all(), 'color' => 1]], ['format' => $format, 'horizontal' => true]);
        }

        if (! $f->itemId) {
            $rows = $svc->grouped('item', $mf)->filter(fn ($r) => (float) $r[$key] != 0.0);
            $charts[] = $this->chart('items', 'Item-wise Consumption', 'Net '.($admin ? 'consumption value' : 'quantity').' of every item issued'.$suffix, 'bar',
                $rows->pluck('label')->all(), [['label' => $label, 'data' => $rows->map(fn ($r) => (float) $r[$key])->all(), 'extra' => $rows->map(fn ($r) => 'Unit of measure: '.$r['uom'])->all(), 'color' => 1]],
                ['format' => $format, 'horizontal' => true]);
        }

        // Pie: category share.
        if (! $f->categoryId && ! $f->itemId) {
            $rows = $svc->grouped('category', $mf)->filter(fn ($r) => (float) $r[$key] > 0);
            $charts[] = $this->chart('categories', 'Consumption by Category', 'Share of net '.($admin ? 'consumption value' : 'quantity').$suffix, 'pie',
                $rows->pluck('label')->all(), [['label' => $label, 'data' => $rows->map(fn ($r) => (float) $r[$key])->all()]], ['format' => $format]);
        }

        // Line: month by month.
        $rows = $svc->grouped('month', $mf)->keyBy('key');
        $months = $this->monthSpan($rows);
        $charts[] = $this->chart('monthly', 'Monthly Consumption Trend', 'Net '.($admin ? 'consumption value' : 'quantity').' per month'.$suffix, 'line',
            array_map(fn (CarbonImmutable $m) => $m->format('M Y'), $months),
            [['label' => $label, 'data' => array_map(fn ($m) => (float) ($rows[$m->format('Y-m')][$key] ?? 0), $months), 'color' => 1]], ['format' => $format]);

        return $charts;
    }

    public function tableTitle(User $user): string
    {
        return 'Supporting detail';
    }

    public function tableColumns(User $user, AnalyticsFilters $f): array
    {
        $cols = [
            ['key' => 'department', 'label' => 'Department', 'type' => 'text', 'sortable' => true],
            ['key' => 'machine', 'label' => 'Machine', 'type' => 'text', 'sortable' => true],
            ['key' => 'item', 'label' => 'Item', 'type' => 'text', 'sortable' => true],
            ['key' => 'category', 'label' => 'Category', 'type' => 'text', 'sortable' => true],
            ['key' => 'uom', 'label' => 'UOM', 'type' => 'text', 'sortable' => true],
            ['key' => 'outward_qty', 'label' => 'Issued', 'type' => 'qty', 'sortable' => true],
            ['key' => 'net_qty', 'label' => 'Net qty', 'type' => 'qty', 'sortable' => true],
        ];

        if ($user->canSeeMoney()) {
            $cols[] = ['key' => 'outward_value', 'label' => 'Issued value', 'type' => 'money', 'sortable' => true];
            $cols[] = ['key' => 'net_value', 'label' => 'Net value', 'type' => 'money', 'sortable' => true];
        }

        return $cols;
    }

    public function tableLinks(): array
    {
        return ['item' => 'item'];
    }

    public function tablePage(User $user, AnalyticsFilters $f, ?string $search, ?string $sort, string $dir, int $page, int $perPage): LengthAwarePaginator
    {
        $paginator = (new ConsumptionAnalytics($user))->detailQuery($f, $search, $sort, $dir)->selectRaw('x.item_id AS _link_item')->paginate($perPage, ['*'], 'page', $page);
        $paginator->setCollection($paginator->getCollection()->map(fn ($r) => (array) $r));

        return $paginator;
    }
}
