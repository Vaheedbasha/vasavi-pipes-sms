<?php

namespace App\Livewire\Stock;

use App\Models\Item;
use App\Models\OpeningStock;
use App\Services\OpeningStockService;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use TallStackUi\Traits\Interactions;

/** Create or edit a DRAFT Opening Stock voucher. Saving never changes stock; posting does. */
#[Layout('layouts.app', ['crumbs' => [['Stock Management'], ['Opening Stock']]])]
#[Title('Opening Stock')]
class OpeningStockForm extends Component
{
    use Interactions;

    #[Locked]
    public ?int $voucherId = null;

    public string $transaction_date = '';

    public string $notes = '';

    /** @var list<array{item_id: string, quantity: string, total_value: string}> */
    public array $lines = [];

    public function mount(?int $id = null): void
    {
        if ($id === null) {
            Gate::authorize('create', OpeningStock::class);
            $this->transaction_date = now()->toDateString();
            $this->lines = [$this->blankLine()];

            return;
        }

        $voucher = OpeningStock::query()->with('lines')->findOrFail($id);
        Gate::authorize('update', $voucher);

        $this->voucherId = $voucher->id;
        $this->transaction_date = $voucher->transaction_date->toDateString();
        $this->notes = (string) $voucher->notes;
        $this->lines = $voucher->lines->map(fn ($l) => [
            'item_id' => (string) $l->item_id,
            'quantity' => (string) (float) $l->quantity,
            'total_value' => (string) (float) $l->total_value,
        ])->all();
    }

    private function blankLine(): array
    {
        return ['item_id' => '', 'quantity' => '', 'total_value' => ''];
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
        $voucher = $this->voucherId ? OpeningStock::query()->findOrFail($this->voucherId) : null;
        $voucher ? Gate::authorize('update', $voucher) : Gate::authorize('create', OpeningStock::class);

        $data = $this->validate([
            'transaction_date' => ['required', 'date', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.item_id' => ['required', 'integer', 'distinct', $this->eligibleItem()],
            'lines.*.quantity' => ['required', 'numeric', 'min:0.01', 'max:9999999999999.99'],
            'lines.*.total_value' => ['required', 'numeric', 'min:0', 'max:9999999999999.99'],
        ], [
            'lines.*.item_id.distinct' => 'Each item can appear only once.',
            'lines.*.item_id.required' => 'Choose an item.',
            'lines.*.quantity.required' => 'Enter the quantity.',
            'lines.*.total_value.required' => 'Enter the total opening value.',
        ], ['transaction_date' => 'date']);

        $voucher = DB::transaction(function () use ($voucher, $data) {
            if ($voucher) {
                $voucher->update(['transaction_date' => $data['transaction_date'], 'notes' => $data['notes'] ?: null]);
                $voucher->lines()->get()->each->delete();
            } else {
                $voucher = OpeningStock::create(['transaction_date' => $data['transaction_date'], 'notes' => $data['notes'] ?: null]);
            }

            foreach ($data['lines'] as $line) {
                $voucher->lines()->create([
                    'item_id' => (int) $line['item_id'],
                    'quantity' => $line['quantity'],
                    'total_value' => $line['total_value'],
                ]);
            }

            return $voucher;
        });

        $this->toast()->success('Draft saved', "{$voucher->code} has not changed stock yet. Post it when it is correct.")->flash()->send();
        $this->redirectRoute('sms.stock.opening.show', $voucher->id, navigate: true);
    }

    private function eligibleItem(): Closure
    {
        return function (string $attribute, $value, Closure $fail) {
            $item = Item::selectable()->find($value);

            if (! $item) {
                $fail('Select an approved, active item.');
            } elseif (OpeningStockService::hasActiveMovements($item)) {
                $fail('This item already has stock; Opening Stock can only be entered once.');
            }
        };
    }

    public function render(): View
    {
        $items = Item::selectable()->with('uom:id,name')->orderBy('name')->get(['id', 'code', 'name', 'uom_id']);

        return view('livewire.stock.opening-stock-form', [
            'itemOptions' => $items->map(fn ($i) => ['label' => "{$i->code} – {$i->name} ({$i->uom?->name})", 'value' => (string) $i->id])->all(),
            'uoms' => $items->mapWithKeys(fn ($i) => [(string) $i->id => $i->uom?->name])->all(),
            'total' => collect($this->lines)->reduce(fn (string $c, $l) => bcadd($c, is_numeric($l['total_value'] ?? null) ? number_format((float) $l['total_value'], 2, '.', '') : '0', 2), '0'),
        ]);
    }
}
