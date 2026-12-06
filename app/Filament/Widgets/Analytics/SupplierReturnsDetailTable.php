<?php

namespace App\Filament\Widgets\Analytics;

use App\Services\Analytics\AnalyticsFilters;

class SupplierReturnsDetailTable extends ReportTableWidget
{
    protected function reportKey(): string
    {
        return 'supplier-returns';
    }

    protected function tableHeading(): string
    {
        return 'Supplier return lines';
    }

    protected function reportFilters(AnalyticsFilters $f): array
    {
        return parent::reportFilters($f) + ['status' => 'posted'];
    }
}
