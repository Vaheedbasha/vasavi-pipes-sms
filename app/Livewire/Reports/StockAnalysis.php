<?php

namespace App\Livewire\Reports;

use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

/** Reports > Stock Analysis. */
#[Layout('layouts.app', ['crumbs' => [['Reports'], ['Stock Analysis']]])]
#[Title('Stock Analysis')]
class StockAnalysis extends AnalyticsPage
{
    protected function reportKey(): string
    {
        return 'stock';
    }
}
