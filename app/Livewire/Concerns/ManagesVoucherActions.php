<?php

namespace App\Livewire\Concerns;

use App\Exceptions\StockException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use LogicException;

/**
 * Post, reverse and delete-draft actions shared by the Opening Stock, Inward and Outward detail pages.
 * Every action re-authorises through the voucher policy and delegates the stock work to the posting service.
 */
trait ManagesVoucherActions
{
    #[Locked]
    public int $voucherId = 0;

    /** True when shown inside a pop-up (Item Details): actions tell the page instead of navigating away. */
    #[Locked]
    public bool $embedded = false;

    public bool $reverseOpen = false;

    public string $reverseReason = '';

    /** @return class-string<Model> */
    abstract protected function voucherModel(): string;

    /** Singular name used in messages, e.g. "Inward". */
    abstract protected function noun(): string;

    abstract protected function postVoucher(Model $voucher): void;

    abstract protected function reverseVoucher(Model $voucher, string $reason): void;

    abstract protected function listRoute(): string;

    protected function voucher(): Model
    {
        return $this->voucherModel()::query()->findOrFail($this->voucherId);
    }

    public function askPost(): void
    {
        $voucher = $this->voucher();
        Gate::authorize('post', $voucher);

        $this->dialog()
            ->question("Post {$voucher->code} to stock?", $this->postWarning())
            ->confirm('Post to stock', 'post')
            ->cancel('Cancel')
            ->send();
    }

    public function post(): void
    {
        $voucher = $this->voucher();
        Gate::authorize('post', $voucher);

        try {
            $this->postVoucher($voucher);
        } catch (StockException $e) {
            $this->toast()->error('Could not post', $e->getMessage())->send();

            return;
        }

        $this->toast()->success("{$this->noun()} posted", "{$voucher->code} is now in the stock ledger.")->send();
        $this->dispatch('stock-changed');
    }

    public function openReverse(): void
    {
        Gate::authorize('reverse', $this->voucher());
        $this->reverseReason = '';
        $this->resetValidation();
        $this->reverseOpen = true;
    }

    public function saveReverse(): void
    {
        $voucher = $this->voucher();
        Gate::authorize('reverse', $voucher);
        $this->validate(['reverseReason' => ['required', 'string', 'max:500']], attributes: ['reverseReason' => 'reason']);

        try {
            $this->reverseVoucher($voucher, trim($this->reverseReason));
        } catch (StockException $e) {
            $this->addError('reverseReason', $e->getMessage());

            return;
        }

        $this->reverseOpen = false;
        $this->dispatch('stock-changed');
        $this->toast()->success("{$this->noun()} reversed", "{$voucher->code} was reversed. The original stays visible.")->send();
    }

    public function askDelete(): void
    {
        $voucher = $this->voucher();
        Gate::authorize('delete', $voucher);

        $this->dialog()
            ->error("Delete draft {$voucher->code}?", 'The draft moves to the Recycle Bin, where an Admin can restore it.')
            ->confirm('Delete draft', 'deleteDraft')
            ->cancel('Keep it')
            ->send();
    }

    public function deleteDraft(): void
    {
        $voucher = $this->voucher();
        Gate::authorize('delete', $voucher);

        try {
            $voucher->delete();
        } catch (LogicException $e) {
            $this->toast()->error('Cannot delete', $e->getMessage())->send();

            return;
        }

        if ($this->embedded) {
            $this->toast()->success('Draft deleted', "{$voucher->code} is in the Recycle Bin.")->send();
            $this->dispatch('stock-changed');
            $this->dispatch('modal-close');

            return;
        }

        $this->toast()->success('Draft deleted', "{$voucher->code} is in the Recycle Bin.")->flash()->send();
        $this->redirectRoute($this->listRoute(), navigate: true);
    }

    protected function postWarning(): string
    {
        return 'This changes stock and cannot be edited afterwards. A mistake is corrected by an Admin reversal.';
    }
}
