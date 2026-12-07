<?php

namespace App\Livewire;

use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use TallStackUi\Traits\Interactions;

/** Living style guide: the reference for every shared visual pattern (Milestone 0). Admin only. */
#[Layout('layouts.app', ['crumbs' => [['Design system'], ['Style guide']]])]
#[Title('Style guide')]
class StyleGuide extends Component
{
    use Interactions;

    public string $sampleText = '';

    public ?int $sampleSelect = null;

    public function showToast(string $kind): void
    {
        match ($kind) {
            'success' => $this->toast()->success('Outward posted', 'Stock updated for 3 items.')->send(),
            'error' => $this->toast()->error('Could not post', 'Insufficient stock for Ball Bearing 6205.')->send(),
            default => $this->toast()->info('Heads up', 'Backups run nightly at 02:00.')->send(),
        };
    }

    public function askConfirmation(): void
    {
        $this->dialog()
            ->question('Post this Outward voucher?', 'Stock will be reduced and the voucher locked. Corrections need a reversal.')
            ->confirm('Post voucher', 'confirmed')
            ->cancel('Cancel')
            ->send();
    }

    public function confirmed(): void
    {
        $this->toast()->success('Confirmed', 'The confirm action ran on the server.')->send();
    }

    public function render(): View
    {
        return view('livewire.style-guide', [
            'palette' => [
                ['Deep Navy', '#142B4A', 'Navigation, strong headings'],
                ['Primary Blue', '#2457C5', 'Primary actions, links, selection'],
                ['Accent Orange', '#F28C28', 'Limited attention cues'],
                ['Light Background', '#F4F7FB', 'Application background'],
                ['Primary Text', '#172B4D', 'Main readable text'],
                ['Success', '#15803D', 'Approved, healthy'],
                ['Warning', '#B45309', 'Pending, reorder'],
                ['Danger', '#B42318', 'Rejected, destructive'],
            ],
            'headers' => [
                ['index' => 'code', 'label' => 'Voucher'],
                ['index' => 'supplier', 'label' => 'Supplier'],
                ['index' => 'date', 'label' => 'Date'],
                ['index' => 'qty', 'label' => 'Quantity', 'align' => 'right'],
                ['index' => 'status', 'label' => 'Status', 'sortable' => false],
            ],
            'rows' => [
                ['code' => 'INW-0042', 'supplier' => 'Kaveri Industrial Supplies', 'date' => '05 Dec 2026', 'qty' => '1,250.00', 'status' => 'posted'],
                ['code' => 'INW-0041', 'supplier' => 'Godavari Safety Supplies', 'date' => '03 Dec 2026', 'qty' => '84.00', 'status' => 'draft'],
                ['code' => 'INW-0040', 'supplier' => 'Pragati Tools and Hardware', 'date' => '01 Dec 2026', 'qty' => '312.50', 'status' => 'pending_approval'],
                ['code' => 'INW-0039', 'supplier' => 'Kaveri Industrial Supplies', 'date' => '28 Nov 2026', 'qty' => '40.00', 'status' => 'reversed'],
            ],
        ]);
    }
}
