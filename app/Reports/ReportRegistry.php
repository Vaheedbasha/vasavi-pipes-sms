<?php

namespace App\Reports;

use App\Models\User;
use Illuminate\Support\Collection;

/** The catalogue of reports shown on the Reports page. */
class ReportRegistry
{
    /** @return Collection<string, Report> keyed by report key */
    public static function all(): Collection
    {
        return collect([
            new CurrentStockReport,
            new InwardReport,
            new OutwardReport,
            new DepartmentReturnsReport,
            new SupplierReturnsReport,
            new StockVerificationReport,
            new StockLedgerReport,
            new ConsumptionGroupReport('department-consumption', 'Department Consumption', 'Net consumption per Department (Outward less accepted returns).', 'department', ['department' => 'Department']),
            new ConsumptionGroupReport('machine-consumption', 'Machine Consumption', 'Net consumption per Machine inside each Department, with the Machine Not Specified bucket.', 'department_machine', ['department' => 'Department', 'machine' => 'Machine']),
            new ConsumptionGroupReport('item-consumption', 'Item Consumption', 'Net consumption per item.', 'item', ['item' => 'Item']),
            new ConsumptionGroupReport('month-wise-consumption', 'Month-wise Consumption', 'Net consumption for each calendar month across the selected period.', 'month_of_year', ['period' => 'Month']),
            new ConsumptionGroupReport('year-month-consumption', 'Year-month-wise Consumption', 'Net consumption for each year and month (YYYY-MM).', 'month', ['month' => 'Year-month']),
            new ConsumptionGroupReport('financial-year-consumption', 'Financial-year Consumption', 'Net consumption per financial year (1 April to 31 March).', 'financial_year', ['period' => 'Financial year']),
        ])->keyBy(fn (Report $r) => $r->key());
    }

    /** @return Collection<string, Report> */
    public static function availableTo(User $user): Collection
    {
        return self::all()->filter(fn (Report $r) => $r->availableTo($user));
    }

    public static function find(string $key): ?Report
    {
        return self::all()->get($key);
    }
}
