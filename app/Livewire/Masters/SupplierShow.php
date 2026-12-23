<?php

namespace App\Livewire\Masters;

use App\Models\InwardTransaction;
use App\Models\Supplier;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/** One supplier: contact details, what they have supplied and their posted Inward vouchers. Money is queried for Admins only. */
#[Layout('layouts.app', ['crumbs' => [['Master Management'], ['Suppliers']]])]
#[Title('Supplier details')]
class SupplierShow extends Component
{
    use WithPagination;

    #[Locked]
    public int $supplierId;

    /** Shown inside a pop-up (Item Details): item and voucher links open in the page instead of navigating. */
    #[Locked]
    public bool $embedded = false;

    public function mount(int $id, bool $embedded = false): void
    {
        $this->embedded = $embedded;
        Gate::authorize('viewAny', Supplier::class);
        $this->supplierId = Supplier::query()->visibleTo(Auth::user())->findOrFail($id)->id;
    }

    public function render(): View
    {
        $user = Auth::user();
        $admin = $user->canSeeMoney();

        $items = DB::table('inward_lines as l')
            ->join('inward_transactions as t', 't.id', '=', 'l.inward_transaction_id')
            ->join('items as i', 'i.id', '=', 'l.item_id')
            ->join('uoms as u', 'u.id', '=', 'i.uom_id')
            ->where('t.supplier_id', $this->supplierId)->where('t.status', 'posted')
            ->groupBy('i.id', 'i.code', 'i.name', 'u.name')
            ->selectRaw('i.id, i.code, i.name, u.name AS uom, SUM(l.quantity) AS quantity, MAX(t.transaction_date) AS last_date'.($admin ? ', SUM(l.line_total) / SUM(l.quantity) AS rate' : ''))
            ->orderBy('i.name')->get();

        $vouchers = InwardTransaction::query()
            ->select(['id', 'code', 'invoice_number', 'transaction_date'])
            ->when($admin, fn ($q) => $q->selectSub(
                DB::table('inward_lines')->selectRaw('COALESCE(SUM(line_total), 0)')->whereColumn('inward_transaction_id', 'inward_transactions.id'),
                'value'
            ))
            ->where('supplier_id', $this->supplierId)->where('status', 'posted')
            ->orderByDesc('transaction_date')->orderByDesc('id')->paginate(15, pageName: 'vp');

        return view('livewire.masters.supplier-show', [
            'supplier' => Supplier::query()->visibleTo($user)->findOrFail($this->supplierId),
            'admin' => $admin,
            'embedded' => $this->embedded,
            'items' => $items,
            'vouchers' => $vouchers,
        ]);
    }
}
