<?php

namespace App\Livewire\Reports;

use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

/** Reports > Consumption Analysis. */
#[Layout('layouts.app', ['crumbs' => [['Reports'], ['Consumption Analysis']]])]
#[Title('Consumption Analysis')]
class ConsumptionAnalysis extends AnalyticsPage
{
    protected function reportKey(): string
    {
        return 'consumption';
    }
}
