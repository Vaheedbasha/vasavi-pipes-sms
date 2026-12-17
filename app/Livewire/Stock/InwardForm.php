<?php

namespace App\Livewire\Stock;

use App\Models\InwardTransaction;
use App\Models\Item;
use App\Models\Supplier;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use TallStackUi\Traits\Interactions;

/** Create or edit a DRAFT Inward voucher. Saving never changes stock; posting does. */
#[Layout('layouts.app', ['crumbs' => [['Stock Management'], ['Inward']]])]
#[Title('Inward')]
class InwardForm extends Component
{
    use Interactions;

    #[Locked]
    public ?int $voucherId = null;

    // Nullable: clearing the searchable dropdown sends null.
    public ?string $supplier_id = '';

    public string $invoice_number = '';

    public string $invoice_date = '';

    public string $transaction_date = '';

    public string $invoice_total = '';

    public string $notes = '';

    /** @var list<array{item_id: string, quantity: string, line_total: string}> */
    public array $lines = [];

    /** Shown inside a pop-up (Item Details): saving and cancelling tell the page instead of navigating. */
    #[Locked]
    public bool $embedded = false;

    public function mount(?int $id = null, bool $embedded = false, ?int $item = null): void
    {
        $this->embedded = $embedded;

        if ($id === null) {
            Gate::authorize('create', InwardTransaction::class);
            $this->invoice_date = $this->transaction_date = now()->toDateString();
            $this->lines = [$this->blankLine()];

            // "Inward" / "Outward" on Item Details: start the first line with that item, if it can be used.
            $item ??= (int) request()->query('item');
            if ($item > 0 && Item::selectable()->whereKey($item)->exists()) {
                $this->lines[0]['item_id'] = (string) $item;
            }

            return;
        }

        $voucher = InwardTransaction::query()->with('lines')->findOrFail($id);
        Gate::authorize('update', $voucher);

        $this->voucherId = $voucher->id;
        $this->supplier_id = (string) $voucher->supplier_id;
        $this->invoice_number = $voucher->invoice_number;
        $this->invoice_date = $voucher->invoice_date->toDateString();
        $this->transaction_date = $voucher->transaction_date->toDateString();
        $this->invoice_total = $voucher->invoice_total !== null ? (string) (float) $voucher->invoice_total : '';
        $this->notes = (string) $voucher->notes;
        $this->lines = $voucher->lines->map(fn ($l) => [
            'item_id' => (string) $l->item_id,
            'quantity' => (string) (float) $l->quantity,
            'line_total' => (string) (float) $l->line_total,
        ])->all();
    }

    private function blankLine(): array
    {
        return ['item_id' => '', 'quantity' => '', 'line_total' => ''];
    }

    public function addLine(): void
    {
        $this->lines[] = $this->blankLine();
    }

    public function removeLine(int $index): void
    {
        unset($this->lines[$index]);
        $this->lines = array_values($this->lines) ?: [$this->blankLine()];
    }

    public function save(): void
    {
        $voucher = $this->voucherId ? InwardTransaction::query()->findOrFail($this->voucherId) : null;
        $voucher ? Gate::authorize('update', $voucher) : Gate::authorize('create', InwardTransaction::class);

        $data = $this->validate([
            'supplier_id' => ['required', 'integer', $this->supplierRule($voucher)],
            'invoice_number' => [
                'required', 'string', 'max:60',
                Rule::unique('inward_transactions', 'invoice_number')
                    ->where('supplier_id', $this->supplier_id)
                    ->whereIn('status', ['draft', 'posted'])
                    ->ignore($voucher?->getKey()),
            ],
            'invoice_date' => ['required', 'date', 'before_or_equal:today'],
            'transaction_date' => ['required', 'date', 'before_or_equal:today'],
            'invoice_total' => ['nullable', 'numeric', 'min:0', 'max:9999999999999.99'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.item_id' => ['required', 'integer', $this->itemRule()],
            'lines.*.quantity' => ['required', 'numeric', 'min:0.01', 'max:9999999999999.99'],
            'lines.*.line_total' => ['required', 'numeric', 'min:0', 'max:9999999999999.99'],
        ], [
            'invoice_number.unique' => 'This supplier invoice has already been entered.',
            'lines.*.item_id.required' => 'Choose an item.',
            'lines.*.quantity.required' => 'Enter the quantity.',
            'lines.*.line_total.required' => 'Enter the item total.',
        ], ['supplier_id' => 'supplier', 'invoice_date' => 'invoice date', 'transaction_date' => 'received date', 'invoice_number' => 'invoice number']);

        $header = [
            'supplier_id' => (int) $data['supplier_id'],
            'invoice_number' => $data['invoice_number'],
            'invoice_date' => $data['invoice_date'],
            'transaction_date' => $data['transaction_date'],
            'invoice_total' => $data['invoice_total'] === null || $data['invoice_total'] === '' ? null : $data['invoice_total'],
            'notes' => $data['notes'] ?: null,
        ];

        $voucher = DB::transaction(function () use ($voucher, $header, $data) {
            if ($voucher) {
                $voucher->update($header);
                $voucher->lines()->get()->each->delete();
            } else {
                $voucher = InwardTransaction::create($header);
            }

            foreach ($data['lines'] as $line) {
                $voucher->lines()->create(['item_id' => (int) $line['item_id'], 'quantity' => $line['quantity'], 'line_total' => $line['line_total']]);
            }

            return $voucher;
        });

        if ($this->embedded) {
            $this->toast()->success('Draft saved', "{$voucher->code} has not changed stock yet. Post it when it is correct.")->send();
            $this->dispatch('voucher-saved', kind: 'inward', id: $voucher->id);

            return;
        }

        $this->toast()->success('Draft saved', "{$voucher->code} has not changed stock yet. Post it when it is correct.")->flash()->send();
        $this->redirectRoute('sms.stock.inward.show', $voucher->id, navigate: true);
    }

    /** Accept an approved, active supplier, or the one already saved on this draft. */
    private function supplierRule(?InwardTransaction $voucher): Closure
    {
        return function (string $attribute, $value, Closure $fail) use ($voucher) {
            if ($voucher && (int) $voucher->supplier_id === (int) $value) {
                return;
            }

            if (! Supplier::selectable()->whereKey($value)->exists()) {
                $fail('Select an approved, active supplier.');
            }
        };
    }

    private function itemRule(): Closure
    {
        return function (string $attribute, $value, Closure $fail) {
            if (! Item::selectable()->whereKey($value)->exists()) {
                $fail('Select an approved, active item.');
            }
        };
    }

    public function render(): View
    {
        $items = Item::selectable()->with('uom:id,name')->orderBy('name')->get(['id', 'code', 'name', 'uom_id']);
        $total = collect($this->lines)->reduce(fn (string $c, $l) => bcadd($c, is_numeric($l['line_total'] ?? null) ? number_format((float) $l['line_total'], 2, '.', '') : '0', 2), '0');

        $difference = null;
        if (is_numeric($this->invoice_total)) {
            $difference = bcsub(number_format((float) $this->invoice_total, 2, '.', ''), $total, 2);
        }

        return view('livewire.stock.inward-form', [
            'supplierOptions' => Supplier::selectable()->orderBy('name')->get(['id', 'code', 'name'])
                ->map(fn ($s) => ['label' => "{$s->code} – {$s->name}", 'value' => (string) $s->id])->all(),
            'itemOptions' => $items->map(fn ($i) => ['label' => "{$i->code} – {$i->name}", 'value' => (string) $i->id])->all(),
            'uoms' => $items->mapWithKeys(fn ($i) => [(string) $i->id => $i->uom?->name])->all(),
            'total' => $total,
            'difference' => $difference,
        ]);
    }
}
