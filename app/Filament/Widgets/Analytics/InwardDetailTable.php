<?php

namespace App\Filament\Widgets\Analytics;

class InwardDetailTable extends ReportTableWidget
{
    protected function reportKey(): string
    {
        return 'inward';
    }

    protected function tableHeading(): string
    {
        return 'Inward lines';
    }
}
