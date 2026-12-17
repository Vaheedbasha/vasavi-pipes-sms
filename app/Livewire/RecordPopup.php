<?php

namespace App\Livewire;

use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * One pop-up host for list screens (reports, registers): an item's details, a supplier, or a voucher, opened from a name
 * in a table. Opening one from inside another keeps a way back. Each pop-up checks its own permissions.
 */
class RecordPopup extends Component
{
    public bool $show = false;

    #[Locked]
    public string $kind = '';

    #[Locked]
    public ?int $recordId = null;

    /** @var list<array{0: string, 1: int|null}> */
    #[Locked]
    public array $trail = [];

    #[Locked]
    public int $nonce = 0;

    private const KINDS = ['item', 'supplier', 'inward-show', 'outward-show'];

    #[On('modal-open')]
    public function open(string $modal, ?int $id = null, bool $push = false): void
    {
        if (! in_array($modal, self::KINDS, true) || $id === null) {
            return;
        }

        $this->trail = $push && $this->show && $this->kind !== '' ? [...$this->trail, [$this->kind, $this->recordId]] : [];
        $this->kind = $modal;
        $this->recordId = $id;
        $this->nonce++;
        $this->show = true;
    }

    /** An item name picked inside a supplier pop-up. */
    #[On('item-pick')]
    public function pickItem(int $id): void
    {
        $this->open('item', $id, true);
    }

    #[On('modal-close')]
    public function close(): void
    {
        $this->show = false;
        $this->trail = [];
    }

    public function back(): void
    {
        [$kind, $id] = array_pop($this->trail) ?? [null, null];
        if ($kind === null) {
            $this->close();

            return;
        }
        $this->kind = $kind;
        $this->recordId = $id;
        $this->nonce++;
    }

    public function render(): View
    {
        $id = $this->recordId ?? 0;

        return view('livewire.record-popup', [
            'title' => match ($this->kind) {
                'item' => 'Item details',
                'supplier' => 'Supplier',
                'inward-show' => 'Inward voucher',
                'outward-show' => 'Outward voucher',
                default => '',
            },
            'size' => match ($this->kind) {
                'item' => '5xl',
                'inward-show', 'outward-show' => '4xl',
                default => '3xl',
            },
            'full' => match ($this->kind) {
                'item' => route('sms.stock.item-details', ['item' => $id]),
                'supplier' => route('sms.masters.suppliers.show', $id),
                'inward-show' => route('sms.stock.inward.show', $id),
                'outward-show' => route('sms.stock.outward.show', $id),
                default => null,
            },
        ]);
    }
}
