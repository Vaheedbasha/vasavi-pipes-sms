<?php

namespace App\Livewire\Stock;

use Livewire\Attributes\Layout;

/**
 * Item Details inside a pop-up (opened from reports and registers): the same card, stock table and graphs, read-only.
 * Nothing here is bound to the address bar, and a click on a supplier or voucher is passed up to the pop-up host.
 */
#[Layout('layouts.app')]
class ItemDetailsPopup extends ItemDetails
{
    // Redeclared without #[Url] so the pop-up never writes to the address bar.
    public string $category = '';

    public ?string $item = '';

    public ?string $supplier = '';

    public string $range = '';

    public string $from = '';

    public string $to = '';

    public bool $low = false;

    protected function embedded(): bool
    {
        return true;
    }

    public function mount(int $item = 0): void
    {
        parent::mount();
        $this->item = (string) $item;
    }

    public function queryStringHandlesPagination(): array
    {
        return [];
    }

    /** The pop-up host owns all pop-ups; ask it to open the supplier or voucher, with a way back here. */
    public function open(string $modal, ?int $id = null): void
    {
        $this->dispatch('modal-open', modal: $modal, id: $id, push: true);
    }
}
