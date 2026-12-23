<?php

namespace App\Livewire\Stock;

use App\Models\Category;
use App\Models\InwardTransaction;
use App\Models\Item;
use App\Models\OpeningStock;
use App\Models\OutwardVoucher;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Reports\ItemStockListReport;
use App\Services\Exports\TableExporter;
use App\Support\FinancialYear;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Stock Management > Item Details: everything about one item (card, stock card for a date range, graphs), or the list
 * of all items until one is chosen. Purchase rates are queried for Admins only.
 */
#[Layout('layouts.app', ['crumbs' => [['Stock Management'], ['Item Details']]])]
#[Title('Item Details')]
class ItemDetails extends Component
{
    use WithPagination;

    #[Url]
    public string $category = '';

    #[Url]
    // Nullable: clearing a searchable dropdown sends null.
    public ?string $item = '';

    #[Url]
    public ?string $supplier = '';

    /** List view only: show items at or below their minimum stock. */
    #[Url]
    public bool $low = false;

    /** '' = all data (the default), or fy (this financial year) | last | custom. */
    #[Url]
    public string $range = '';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    public string $consumptionBy = 'month';

    public string $departmentBy = 'month';

    public string $priceBy = 'month';

    /** What the pop-up is showing. The pop-up's own component checks permissions; these only choose which one to mount. */
    public bool $showModal = false;

    #[Locked]
    public string $modal = '';

    #[Locked]
    public ?int $modalId = null;

    /** Pop-ups opened from inside another pop-up, so "Back" can return to them. @var list<array{0: string, 1: int|null}> */
    #[Locked]
    public array $trail = [];

    #[Locked]
    public int $nonce = 0;

    private const MODALS = ['item-form', 'inward-form', 'outward-form', 'inward-show', 'outward-show', 'supplier'];

    /** True in the read-only pop-up variant, which has no page header, filters or action buttons. */
    protected function embedded(): bool
    {
        return false;
    }

    public function mount(): void
    {
        Gate::authorize('viewAny', Item::class);
        Gate::authorize('viewAny', StockMovement::class);
        $this->item ??= '';
        $this->syncFromItem();
    }

    public function open(string $modal, ?int $id = null): void
    {
        $this->openModal($modal, $id);
    }

    #[On('modal-open')]
    public function openModal(string $modal, ?int $id = null, bool $push = false): void
    {
        if (! in_array($modal, self::MODALS, true)) {
            return;
        }

        $this->trail = $push && $this->showModal && $this->modal !== '' ? [...$this->trail, [$this->modal, $this->modalId]] : [];
        $this->modal = $modal;
        $this->modalId = $id;
        $this->nonce++;
        $this->showModal = true;
    }

    #[On('modal-close')]
    public function closeModal(): void
    {
        $this->showModal = false;
        $this->trail = [];
    }

    public function backModal(): void
    {
        [$modal, $id] = array_pop($this->trail) ?? [null, null];
        if ($modal === null) {
            $this->closeModal();

            return;
        }
        $this->modal = $modal;
        $this->modalId = $id;
        $this->nonce++;
    }

    /** A new or edited voucher draft was saved: show it, with its Post button. */
    #[On('voucher-saved')]
    public function voucherSaved(string $kind, int $id): void
    {
        $this->modal = $kind === 'outward' ? 'outward-show' : 'inward-show';
        $this->modalId = $id;
        $this->nonce++;
    }

    #[On('item-saved')]
    public function itemSaved(int $id, bool $created = false): void
    {
        $this->closeModal();
        if ($created) {
            $this->item = (string) $id;
            $this->syncFromItem();
            $this->resetPage();
        }
    }

    /** An item was picked inside a pop-up (for example from a supplier's list). */
    #[On('item-pick')]
    public function pickItem(int $id): void
    {
        $this->closeModal();
        $this->item = (string) $id;
        $this->syncFromItem();
        $this->resetPage();
    }

    /** Stock changed inside a pop-up; hearing the event is enough, the page redraws itself. */
    #[On('stock-changed')]
    public function stockChanged(): void {}

    public function updatedLow(): void
    {
        $this->resetPage();
    }

    public function updatedCategory(): void
    {
        if ($this->item !== '' && $this->category !== '' && ! $this->items()->whereKey((int) $this->item)->exists()) {
            $this->item = '';
        }
        $this->resetPage();
    }

    public function updatedItem(): void
    {
        $this->item ??= '';

        // Closing the item returns to the plain list: the category and supplier were only set by opening it.
        if ($this->item === '') {
            $this->reset('category', 'supplier', 'low');
            $this->resetPage();

            return;
        }

        $this->syncFromItem();
    }

    /** Choosing an item sets its category and drops a supplier that never supplied it. */
    private function syncFromItem(): void
    {
        if (! ctype_digit((string) $this->item)) {
            return;
        }

        $record = Item::query()->visibleTo(Auth::user())->find((int) $this->item, ['id', 'category_id']);
        if (! $record) {
            return;
        }

        $this->category = (string) $record->category_id;
        if ($this->supplier !== '' && $this->supplier !== null && ! $this->suppliersOfItems(itemId: $record->id)->contains((int) $this->supplier)) {
            $this->supplier = '';
        }
    }

    /** Ids of suppliers with a posted receipt of this item, or of any item in the category. */
    private function suppliersOfItems(?int $itemId = null, ?int $category = null): Collection
    {
        return DB::table('inward_lines as l')
            ->join('inward_transactions as t', 't.id', '=', 'l.inward_transaction_id')
            ->join('items as i', 'i.id', '=', 'l.item_id')
            ->where('t.status', 'posted')
            ->when($itemId, fn ($q) => $q->where('l.item_id', $itemId))
            ->when($category, fn ($q) => $q->where('i.category_id', $category))
            ->distinct()->pluck('t.supplier_id')->map(fn ($id) => (int) $id);
    }

    public function updatedSupplier(): void
    {
        $this->supplier ??= '';
        if ($this->item !== '' && $this->supplier !== '' && ! $this->items()->whereKey((int) $this->item)->exists()) {
            $this->item = '';
        }
        $this->resetPage();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['from', 'to'], true)) {
            $this->range = 'custom';
        }
        if (in_array($property, ['item', 'from', 'to'], true)) {
            $this->resetPage();
        }
    }

    public function setRange(string $range): void
    {
        if ($range === 'custom') {
            // Start from the dates on screen, so the person only changes what they need to.
            [$this->from, $this->to] = $this->dates();
        } else {
            $this->reset('from', 'to');
        }
        $this->range = in_array($range, ['fy', 'last', 'custom'], true) ? $range : '';
        $this->resetPage();
    }

    private function items(): Builder
    {
        return Item::query()->visibleTo(Auth::user())
            ->when($this->low, fn (Builder $q) => $q->where('items.min_stock', '>', 0)
                ->whereRaw('COALESCE((SELECT quantity FROM item_balances WHERE item_balances.item_id = items.id), 0) <= items.min_stock'))
            ->when($this->category !== '', fn (Builder $q) => $q->where('category_id', (int) $this->category))
            ->when($this->supplier !== '', fn (Builder $q) => $q->whereIn('items.id', DB::table('inward_lines as l')
                ->join('inward_transactions as t', 't.id', '=', 'l.inward_transaction_id')
                ->where('t.status', 'posted')->where('t.supplier_id', (int) $this->supplier)->select('l.item_id')));
    }

    /** The chosen range: all data by default, with the current financial year for an unreadable custom date. @return array{0: string, 1: string} */
    private function dates(): array
    {
        $today = CarbonImmutable::today()->toDateString();

        if ($this->range === 'all' || ($this->range === '' && $this->from.$this->to === '')) {
            $span = StockMovement::query()->where('item_id', (int) $this->item)
                ->selectRaw('MIN(transaction_date) AS first, MAX(transaction_date) AS last')->toBase()->first();

            return [$span?->first ?? $today, max($today, $span?->last ?? $today)];
        }

        [$start, $end] = FinancialYear::range(FinancialYear::current() - ($this->range === 'last' ? 1 : 0));
        $valid = fn (string $d) => preg_match('/^(19|20)\d{2}-\d{2}-\d{2}$/', $d) && checkdate((int) substr($d, 5, 2), (int) substr($d, 8, 2), (int) substr($d, 0, 4));

        $from = $valid($this->from) ? $this->from : $start;
        $to = $valid($this->to) ? $this->to : min($end, CarbonImmutable::today()->toDateString());

        return $from <= $to ? [$from, $to] : [$to, $from];
    }

    /**
     * One row per ledger movement in date order, each carrying the stock before and after it.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function stockCard(Item $item, string $from, string $to): Collection
    {
        $before = StockMovement::query()->where('item_id', $item->id)->where('transaction_date', '<', $from)
            ->selectRaw('COALESCE(SUM(quantity_in - quantity_out), 0) AS qty')->value('qty');
        $balance = (string) $before;

        return StockMovement::query()
            ->select(['id', 'item_id', 'movement_type', 'source_type', 'source_id', 'transaction_date', 'quantity_in', 'quantity_out'])
            ->with('source')
            ->where('item_id', $item->id)->whereBetween('transaction_date', [$from, $to])
            ->orderBy('transaction_date')->orderBy('id')->get()
            ->values()
            ->map(function (StockMovement $m, int $i) use (&$balance) {
                $opening = $balance;
                $balance = bcadd($balance, bcsub((string) $m->quantity_in, (string) $m->quantity_out, 2), 2);
                $route = match (true) {
                    $m->source instanceof InwardTransaction => 'sms.stock.inward.show',
                    $m->source instanceof OutwardVoucher => 'sms.stock.outward.show',
                    $m->source instanceof OpeningStock => 'sms.stock.opening.show',
                    default => null,
                };

                $kind = match (true) {
                    $m->source instanceof InwardTransaction => 'inward',
                    $m->source instanceof OutwardVoucher => 'outward',
                    default => null,
                };

                return [
                    'no' => $i + 1,
                    'kind' => $kind,
                    'sourceId' => $m->source_id,
                    'date' => $m->transaction_date,
                    'type' => $m->movement_type,
                    'code' => $m->source?->code,
                    'url' => $route ? route($route, $m->source_id) : null,
                    'opening' => (float) $opening,
                    'in' => (float) $m->quantity_in,
                    'out' => (float) $m->quantity_out,
                    'closing' => (float) $balance,
                ];
            });
    }

    /** Ordered bucket key => axis label for the range, by month or by financial year. @return array<string, string> */
    private function buckets(string $by, string $from, string $to): array
    {
        $buckets = [];
        $day = CarbonImmutable::parse($from)->startOfMonth();
        $last = CarbonImmutable::parse($to);
        while ($day <= $last) {
            [$key, $label] = $this->bucket($by, $day);
            $buckets[$key] = $label;
            $day = $day->addMonth();
        }

        return $buckets;
    }

    /** @return array{0: string, 1: string} */
    private function bucket(string $by, CarbonImmutable $day): array
    {
        if ($by === 'year') {
            $year = FinancialYear::startYearFor($day);

            return ['y'.$year, FinancialYear::label($year)];
        }

        return [$day->format('Y-m'), $day->format('M Y')];
    }

    /** @return array{labels: list<string>, data: list<float>} */
    private function consumption(Collection $issues, string $from, string $to): array
    {
        $buckets = $this->buckets($this->consumptionBy, $from, $to);
        $sums = array_fill_keys(array_keys($buckets), 0.0);
        foreach ($issues as $row) {
            $sums[$this->bucket($this->consumptionBy, CarbonImmutable::parse($row->transaction_date))[0]] += (float) $row->quantity;
        }

        return ['labels' => array_values($buckets), 'data' => array_values($sums)];
    }

    /** @return array{labels: list<string>, datasets: list<array<string, mixed>>} */
    private function departments(Collection $issues, string $from, string $to): array
    {
        $buckets = $this->buckets($this->departmentBy, $from, $to);
        $series = [];
        foreach ($issues as $row) {
            $series[$row->department] ??= array_fill_keys(array_keys($buckets), 0.0);
            $series[$row->department][$this->bucket($this->departmentBy, CarbonImmutable::parse($row->transaction_date))[0]] += (float) $row->quantity;
        }
        ksort($series);

        return [
            'labels' => array_values($buckets),
            'datasets' => collect($series)->map(fn (array $data, string $name) => ['label' => $name, 'data' => array_values($data)])->values()->all(),
        ];
    }

    /**
     * Purchase rate (value / quantity of posted Inward lines) per bucket. Buckets without a purchase are left out.
     *
     * @return array{labels: list<string>, data: list<float>}
     */
    private function price(Item $item, string $from, string $to): array
    {
        $rows = DB::table('inward_lines as l')->join('inward_transactions as t', 't.id', '=', 'l.inward_transaction_id')
            ->where('l.item_id', $item->id)->where('t.status', 'posted')->whereBetween('t.transaction_date', [$from, $to])
            ->orderBy('t.transaction_date')->get(['t.transaction_date', 'l.quantity', 'l.line_total']);

        $sums = [];
        foreach ($rows as $row) {
            [$key, $label] = $this->bucket($this->priceBy, CarbonImmutable::parse($row->transaction_date));
            $sums[$key] ??= ['label' => $label, 'qty' => 0.0, 'value' => 0.0];
            $sums[$key]['qty'] += (float) $row->quantity;
            $sums[$key]['value'] += (float) $row->line_total;
        }

        return [
            'labels' => array_column($sums, 'label'),
            'data' => array_values(array_map(fn (array $s) => round($s['value'] / $s['qty'], 2), $sums)),
        ];
    }

    /** Everyone this item has been received from, most recent first. Rates are selected for Admins only. */
    private function suppliersOf(Item $item, bool $admin): Collection
    {
        return DB::table('inward_lines as l')
            ->join('inward_transactions as t', 't.id', '=', 'l.inward_transaction_id')
            ->join('suppliers as s', 's.id', '=', 't.supplier_id')
            ->where('l.item_id', $item->id)->where('t.status', 'posted')
            ->groupBy('s.id', 's.name')
            ->selectRaw('s.id, s.name, COUNT(DISTINCT t.id) AS receipts, SUM(l.quantity) AS quantity, MAX(t.transaction_date) AS last_date'.($admin ? ', SUM(l.line_total) / SUM(l.quantity) AS rate' : ''))
            ->orderByDesc('last_date')->get();
    }

    public function exportExcel(string $scope = 'filtered'): StreamedResponse
    {
        return $this->downloadList('xlsx', $scope);
    }

    public function exportPdf(string $scope = 'filtered'): StreamedResponse
    {
        return $this->downloadList('pdf', $scope);
    }

    /** The item list as a file, following the Category / Supplier / low-stock choices on screen. */
    private function downloadList(string $format, string $scope): StreamedResponse
    {
        Gate::authorize('viewAny', Item::class);

        $filtered = $scope !== 'all';
        $parts = [];
        if ($filtered && ctype_digit($this->category)) {
            $parts[] = 'Category: '.(Category::find((int) $this->category)?->name ?? '?');
        }
        if ($filtered && ctype_digit((string) $this->supplier)) {
            $parts[] = 'Supplier: '.(Supplier::find((int) $this->supplier)?->name ?? '?');
        }
        if ($filtered && $this->low) {
            $parts[] = 'Equal to or below minimum stock';
        }

        $file = TableExporter::export(
            new ItemStockListReport(Auth::user()), Auth::user(), $format,
            $filtered ? ['category_id' => $this->category !== '' ? $this->category : null, 'supplier_id' => $this->supplier !== '' ? $this->supplier : null, 'low_stock' => $this->low] : [],
            null, $filtered ? 'filtered' : 'all', $parts === [] ? 'none (all records)' : implode('; ', $parts),
        );

        return response()->streamDownload(function () use ($file) {
            readfile($file['path']);
            @unlink($file['path']);
        }, $file['filename'], ['Content-Type' => $file['mime']]);
    }

    public function render(): View
    {
        $user = Auth::user();
        $admin = $user->canSeeMoney();

        $record = ctype_digit((string) $this->item)
            ? Item::query()->visibleTo($user)->with(['category:id,name', 'uom:id,name', 'balance' => fn ($q) => $admin ? $q : $q->select('item_id', 'quantity')])->find((int) $this->item)
            : null;

        [$from, $to] = $this->dates();
        $data = [
            'mode' => $this->range !== '' ? $this->range : ($this->from.$this->to !== '' ? 'custom' : 'all'),
            'supplierOptions' => Supplier::query()->visibleTo($user)
                ->when($record || $this->category !== '', fn (Builder $q) => $q->whereIn('suppliers.id', $this->suppliersOfItems($record?->id, $record ? null : (int) $this->category)))
                ->orderBy('name')->get(['id', 'name'])
                ->map(fn (Supplier $s) => ['label' => $s->name, 'value' => (string) $s->id])->all(),
            'admin' => $admin,
            'embedded' => $this->embedded(),
            'record' => $record,
            'rangeFrom' => $from,
            'rangeTo' => $to,
            'categories' => Category::query()->visibleTo($user)
                ->when(ctype_digit((string) $this->supplier), fn (Builder $q) => $q->whereIn('categories.id', DB::table('inward_lines as l')
                    ->join('inward_transactions as t', 't.id', '=', 'l.inward_transaction_id')
                    ->join('items as i', 'i.id', '=', 'l.item_id')
                    ->where('t.status', 'posted')->where('t.supplier_id', (int) $this->supplier)->select('i.category_id')))
                ->orderBy('name')->get(['id', 'name']),
            'modalTitle' => match ($this->modal) {
                'item-form' => $this->modalId ? 'Edit item' : 'Add new item',
                'inward-form' => $this->modalId ? 'Edit inward draft' : 'New inward',
                'outward-form' => $this->modalId ? 'Edit outward draft' : 'New outward',
                'inward-show' => 'Inward voucher',
                'outward-show' => 'Outward voucher',
                'supplier' => 'Supplier',
                default => '',
            },
            'modalSize' => match ($this->modal) {
                'inward-form', 'outward-form' => '5xl',
                'inward-show', 'outward-show' => '4xl',
                'supplier' => '3xl',
                default => '2xl',
            },
            'modalFull' => match ($this->modal) {
                'inward-show' => route('sms.stock.inward.show', $this->modalId ?? 0),
                'outward-show' => route('sms.stock.outward.show', $this->modalId ?? 0),
                'supplier' => route('sms.masters.suppliers.show', $this->modalId ?? 0),
                default => null,
            },
            // With an item open the other filters are hidden, so the picker offers every item.
            'itemOptions' => ($record ? Item::query()->visibleTo($user) : $this->items())->orderBy('name')->get(['id', 'code', 'name'])
                ->map(fn (Item $i) => ['label' => "{$i->code} – {$i->name}", 'value' => (string) $i->id])->all(),
        ];

        if (! $record) {
            return view('livewire.stock.item-details', $data + [
                'list' => $this->items()->with(['category:id,name', 'uom:id,name', 'balance' => fn ($q) => $admin ? $q : $q->select('item_id', 'quantity')])->orderBy('name')->paginate(25),
            ]);
        }

        // Balances are worked out oldest first; the table reads newest first, numbered from the top.
        $card = $this->stockCard($record, $from, $to)->reverse()->values()
            ->map(fn (array $row, int $i) => ['no' => $i + 1] + $row);
        $perPage = 50;
        $pages = max(1, (int) ceil($card->count() / $perPage));
        $page = min(max(1, (int) $this->getPage()), $pages);

        $issues = DB::table('outward_lines as l')
            ->join('outward_vouchers as v', 'v.id', '=', 'l.outward_voucher_id')
            ->join('departments as d', 'd.id', '=', 'l.department_id')
            ->where('l.item_id', $record->id)->where('v.status', 'posted')->whereBetween('v.transaction_date', [$from, $to])
            ->get(['v.transaction_date', 'l.quantity', 'd.name as department']);

        return view('livewire.stock.item-details', $data + [
            'suppliers' => $this->suppliersOf($record, $admin),
            'rows' => $card->forPage($page, $perPage),
            'page' => $page,
            'pages' => $pages,
            'totalRows' => $card->count(),
            'consumption' => $this->consumption($issues, $from, $to),
            'department' => $this->departments($issues, $from, $to),
            'price' => $admin ? $this->price($record, $from, $to) : null,
        ]);
    }
}
