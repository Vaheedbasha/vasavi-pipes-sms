<?php

namespace App\Filament\Widgets\Analytics;

use App\Services\Analytics\AnalyticsFilters;

class VerificationDetailTable extends ReportTableWidget
{
    protected function reportKey(): string
    {
        return 'stock-verification';
    }

    protected function tableHeading(): string
    {
        return 'Verification lines';
    }

    protected function reportFilters(AnalyticsFilters $f): array
    {
        return parent::reportFilters($f) + ['status' => 'posted'];
    }
}
