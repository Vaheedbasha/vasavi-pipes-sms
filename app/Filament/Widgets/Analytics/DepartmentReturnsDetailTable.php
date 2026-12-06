<?php

namespace App\Filament\Widgets\Analytics;

class DepartmentReturnsDetailTable extends ReportTableWidget
{
    protected function reportKey(): string
    {
        return 'department-returns';
    }

    protected function tableHeading(): string
    {
        return 'Department return lines';
    }
}
