<?php

namespace App\Livewire\Stock;

use App\Livewire\Concerns\ManagesVoucherActions;
use App\Models\InwardTransaction;
use App\Services\InwardService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use TallStackUi\Traits\Interactions;

#[Layout('layouts.app', ['crumbs' => [['Stock Management'], ['Inward']]])]
#[Title('Inward')]
class InwardShow extends Component
{
    use Interactions;
    use ManagesVoucherActions;

    public function mount(int $id, bool $embedded = false): void
    {
        $this->embedded = $embedded;
        $this->voucherId = $id;
        Gate::authorize('view', $this->voucher());
    }

    protected function voucherModel(): string
    {
        return InwardTransaction::class;
    }

    protected function noun(): string
    {
        return 'Inward';
    }

    protected function listRoute(): string
    {
        return 'sms.stock.inward';
    }

    protected function postVoucher(Model $voucher): void
    {
        InwardService::post($voucher, Auth::user());
    }

    protected function reverseVoucher(Model $voucher, string $reason): void
    {
        InwardService::reverse($voucher, Auth::user(), $reason);
    }

    protected function postWarning(): string
    {
        return 'This adds the quantities to stock and updates the weighted average cost. It cannot be edited afterwards; a mistake is corrected by an Admin reversal.';
    }

    public function render(): View
    {
        $admin = Auth::user()?->canSeeMoney() ?? false;

        $voucher = InwardTransaction::query()->with(['supplier', 'creator:id,name', 'poster:id,name'])->findOrFail($this->voucherId);
        // Operators get the quantity only; amounts are never loaded for them.
        $lines = $voucher->lines()->with('item:id,code,name', 'uom:id,name')
            ->when(! $admin, fn ($q) => $q->select(['id', 'inward_transaction_id', 'item_id', 'uom_id', 'quantity']))
            ->get();

        return view('livewire.stock.inward-show', ['voucher' => $voucher, 'lines' => $lines, 'admin' => $admin]);
    }
}
