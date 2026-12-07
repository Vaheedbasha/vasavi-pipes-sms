<?php

namespace App\Livewire;

use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Landing page of the new UI. The real dashboard arrives in Milestone 8; until then this points to the current one. */
#[Layout('layouts.app', ['crumbs' => [['Dashboard']]])]
#[Title('Dashboard')]
class Home extends Component
{
    public function render(): View
    {
        return view('livewire.home');
    }
}
