<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Department;
use App\Models\InwardTransaction;
use App\Models\Item;
use App\Models\Machine;
use App\Models\OpeningStock;
use App\Models\OutwardVoucher;
use App\Models\Supplier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * The top-bar search: items, suppliers, vouchers and masters that match the typed text. A few rows per kind, each with a
 * link to the page that shows it. Visibility follows the same rules as the screens themselves, and no money is returned.
 */
class GlobalSearchController extends Controller
{
    /** Generous on purpose: the list scrolls, and a person searching wants every match. */
    private const PER_KIND = 100;

    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        $term = trim((string) $request->query('q', ''));

        if (mb_strlen($term) < 2) {
            return response()->json(['results' => []]);
        }

        $like = '%'.addcslashes(mb_substr($term, 0, 60), '\\%_').'%';
        $out = [];
        $add = function (string $group, string $label, string $sub, string $url) use (&$out) {
            $out[] = ['group' => $group, 'label' => $label, 'sub' => $sub, 'url' => $url];
        };

        if (Gate::allows('viewAny', Item::class)) {
            Item::query()->visibleTo($user)->with('category:id,name')
                ->where(fn (Builder $q) => $q->where('name', 'like', $like)->orWhere('code', 'like', $like)
                    ->orWhereHas('category', fn (Builder $c) => $c->where('name', 'like', $like)))
                ->orderBy('name')->limit(self::PER_KIND)->get(['id', 'code', 'name', 'category_id'])
                ->each(fn (Item $i) => $add('Item', $i->name, trim($i->code.' · '.$i->category?->name, ' ·'), route('sms.stock.item-details', ['item' => $i->id])));
        }

        if (Gate::allows('viewAny', Supplier::class)) {
            Supplier::query()->visibleTo($user)
                ->where(fn (Builder $q) => $q->where('name', 'like', $like)->orWhere('code', 'like', $like))
                ->orderBy('name')->limit(self::PER_KIND)->get(['id', 'code', 'name'])
                ->each(fn (Supplier $s) => $add('Supplier', $s->name, (string) $s->code, route('sms.masters.suppliers.show', $s->id)));
        }

        InwardTransaction::query()->with('supplier:id,name')
            ->where(fn (Builder $q) => $q->where('code', 'like', $like)->orWhere('invoice_number', 'like', $like))
            ->latest('id')->limit(self::PER_KIND)->get()
            ->each(fn (InwardTransaction $v) => $add('Inward', $v->code, trim(($v->supplier?->name ?? '').' · '.$v->transaction_date?->format('d M Y').' · '.ucfirst((string) ($v->status->value ?? $v->status)), ' ·'), route('sms.stock.inward.show', $v->id)));

        OutwardVoucher::query()->with('department:id,name')
            ->where(fn (Builder $q) => $q->where('code', 'like', $like)->orWhere('requested_by', 'like', $like))
            ->latest('id')->limit(self::PER_KIND)->get()
            ->each(fn (OutwardVoucher $v) => $add('Outward', $v->code, trim(($v->department?->name ?? '').' · '.$v->transaction_date?->format('d M Y').' · '.ucfirst((string) ($v->status->value ?? $v->status)), ' ·'), route('sms.stock.outward.show', $v->id)));

        OpeningStock::query()->where('code', 'like', $like)->latest('id')->limit(self::PER_KIND)->get()
            ->each(fn (OpeningStock $v) => $add('Opening stock', $v->code, $v->transaction_date?->format('d M Y').' · '.ucfirst((string) ($v->status->value ?? $v->status)), route('sms.stock.opening.show', $v->id)));

        // Masters open their list with the search already typed in.
        if (Gate::allows('viewAny', Category::class)) {
            Category::query()->visibleTo($user)->where(fn (Builder $q) => $q->where('name', 'like', $like)->orWhere('code', 'like', $like))
                ->orderBy('name')->limit(self::PER_KIND)->get(['id', 'code', 'name'])
                ->each(fn (Category $c) => $add('Category', $c->name, (string) $c->code, route('sms.masters.categories', ['q' => $c->name])));
        }
        if (Gate::allows('viewAny', Department::class)) {
            Department::query()->where('name', 'like', $like)->orderBy('name')->limit(self::PER_KIND)->get(['id', 'name'])
                ->each(fn (Department $d) => $add('Department', $d->name, '', route('sms.masters.departments', ['q' => $d->name])));
        }
        if (Gate::allows('viewAny', Machine::class)) {
            Machine::query()->where(fn (Builder $q) => $q->where('name', 'like', $like)->orWhere('code', 'like', $like))->orderBy('name')->limit(self::PER_KIND)->get(['id', 'code', 'name'])
                ->each(fn (Machine $m) => $add('Machine', $m->name, (string) $m->code, route('sms.masters.machines', ['q' => $m->name])));
        }

        return response()->json(['results' => $out]);
    }
}
