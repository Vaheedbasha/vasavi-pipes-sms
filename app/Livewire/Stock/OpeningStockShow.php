<?php

namespace App\Livewire\Stock;

use App\Livewire\Concerns\ManagesVoucherActions;
use App\Models\OpeningStock;
use App\Services\OpeningStockService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use TallStackUi\Traits\Interactions;

#[Layout('layouts.app', ['crumbs' => [['Stock Management'], ['Opening Stock']]])]
#[Title('Opening Stock')]
class OpeningStockShow extends Component
{
    use Interactions;
    use ManagesVoucherActions;

    public function mount(int $id): void
    {
        $this->voucherId = $id;
        Gate::authorize('view', $this->voucher());
    }

    protected function voucherModel(): string
    {
        return OpeningStock::class;
    }

    protected function noun(): string
    {
        return 'Opening Stock';
    }

    protected function listRoute(): string
    {
        return 'sms.stock.opening';
    }

    protected function postVoucher(Model $voucher): void
    {
        OpeningStockService::post($voucher, Auth::user());
    }

    protected function reverseVoucher(Model $voucher, string $reason): void
    {
        OpeningStockService::reverse($voucher, Auth::user(), $reason);
    }

    protected function postWarning(): string
    {
        return 'This sets the opening quantity and value of each item and cannot be edited afterwards. A mistake is corrected by an Admin reversal.';
    }

    public function render(): View
    {
        $admin = Auth::user()?->canSeeMoney() ?? false;

        // Operators get the quantity only; value columns are never loaded for them.
        $voucher = OpeningStock::query()->with(['creator:id,name', 'poster:id,name'])->findOrFail($this->voucherId);
        $lines = $voucher->lines()->with('item:id,code,name,uom_id', 'item.uom:id,name')
            ->when(! $admin, fn ($q) => $q->select(['id', 'opening_stock_id', 'item_id', 'quantity']))
            ->get();

        return view('livewire.stock.opening-stock-show', ['voucher' => $voucher, 'lines' => $lines, 'admin' => $admin]);
    }
}
