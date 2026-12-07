<?php

namespace App\Livewire\Reports;

use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

/** Reports > Inward Analysis. */
#[Layout('layouts.app', ['crumbs' => [['Reports'], ['Inward Analysis']]])]
#[Title('Inward Analysis')]
class InwardAnalysis extends AnalyticsPage
{
    protected function reportKey(): string
    {
        return 'inward';
    }
}
