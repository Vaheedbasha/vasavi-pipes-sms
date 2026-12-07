<?php

namespace App\Livewire\Reports;

use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

/** Reports > Financial Year Comparison. */
#[Layout('layouts.app', ['crumbs' => [['Reports'], ['Financial Year Comparison']]])]
#[Title('Financial Year Comparison')]
class FinancialYearComparison extends AnalyticsPage
{
    protected function reportKey(): string
    {
        return 'financial-year';
    }
}
