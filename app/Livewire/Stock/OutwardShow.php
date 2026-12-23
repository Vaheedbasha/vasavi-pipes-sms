<?php

namespace App\Livewire\Stock;

use App\Livewire\Concerns\ManagesVoucherActions;
use App\Models\OutwardVoucher;
use App\Services\OutwardService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use TallStackUi\Traits\Interactions;

#[Layout('layouts.app', ['crumbs' => [['Stock Management'], ['Outward']]])]
#[Title('Outward')]
class OutwardShow extends Component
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
        return OutwardVoucher::class;
    }

    protected function noun(): string
    {
        return 'Outward';
    }

    protected function listRoute(): string
    {
        return 'sms.stock.outward';
    }

    protected function postVoucher(Model $voucher): void
    {
        OutwardService::post($voucher, Auth::user());
    }

    protected function reverseVoucher(Model $voucher, string $reason): void
    {
        OutwardService::reverse($voucher, Auth::user(), $reason);
    }

    protected function postWarning(): string
    {
        return 'This issues the quantities from stock and fixes their value at the current average cost. It cannot be edited afterwards; a mistake is corrected by an Admin reversal.';
    }

    public function render(): View
    {
        $admin = Auth::user()?->canSeeMoney() ?? false;

        $voucher = OutwardVoucher::query()->with(['department:id,code,name', 'creator:id,name', 'poster:id,name'])->findOrFail($this->voucherId);
        // Operators get the quantity only; cost and value are never loaded for them.
        $lines = $voucher->lines()->with('item:id,code,name', 'uom:id,name', 'machine:id,code,name')
            ->when(! $admin, fn ($q) => $q->select(['id', 'outward_voucher_id', 'item_id', 'uom_id', 'machine_id', 'quantity']))
            ->get();

        return view('livewire.stock.outward-show', [
            'voucher' => $voucher,
            'lines' => $lines,
            'attachments' => $voucher->attachments()->get(),
            'admin' => $admin,
        ]);
    }
}
