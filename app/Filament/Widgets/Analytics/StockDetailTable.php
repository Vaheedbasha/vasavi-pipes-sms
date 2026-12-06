<?php

namespace App\Filament\Widgets\Analytics;

class StockDetailTable extends ReportTableWidget
{
    protected function reportKey(): string
    {
        return 'current-stock';
    }

    protected function tableHeading(): string
    {
        return 'Current stock by item';
    }
}
