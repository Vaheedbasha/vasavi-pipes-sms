<?php

namespace App\Livewire\Stock;

use App\Exceptions\StockException;
use App\Models\Department;
use App\Models\Item;
use App\Models\ItemBalance;
use App\Models\Machine;
use App\Models\OutwardAttachment;
use App\Models\OutwardVoucher;
use App\Services\OutwardService;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use LogicException;
use TallStackUi\Traits\Interactions;

/** Create or edit a DRAFT Outward voucher. Saving never changes stock; posting does (and needs an attachment). */
#[Layout('layouts.app', ['crumbs' => [['Stock Management'], ['Outward']]])]
#[Title('Outward')]
class OutwardForm extends Component
{
    use Interactions;
    use WithFileUploads;

    #[Locked]
    public ?int $voucherId = null;

    public string $department_id = '';

    public string $transaction_date = '';

    public string $requested_by = '';

    public string $notes = '';

    /** @var list<array{item_id: string, quantity: string, machine_id: string}> */
    public array $lines = [];

    /** @var array<int, mixed> files chosen in this session, stored when the draft is saved */
    public array $newFiles = [];

    /** Shown inside a pop-up (Item Details): saving and cancelling tell the page instead of navigating. */
    #[Locked]
    public bool $embedded = false;

    public function mount(?int $id = null, bool $embedded = false, ?int $item = null): void
    {
        $this->embedded = $embedded;

        if ($id === null) {
            Gate::authorize('create', OutwardVoucher::class);
            $this->transaction_date = now()->toDateString();
            $this->lines = [$this->blankLine()];

            // "Inward" / "Outward" on Item Details: start the first line with that item, if it can be used.
            $item ??= (int) request()->query('item');
            if ($item > 0 && Item::selectable()->whereKey($item)->exists()) {
                $this->lines[0]['item_id'] = (string) $item;
            }

            return;
        }

        $voucher = OutwardVoucher::query()->with('lines')->findOrFail($id);
        Gate::authorize('update', $voucher);

        $this->voucherId = $voucher->id;
        $this->department_id = (string) $voucher->department_id;
        $this->transaction_date = $voucher->transaction_date->toDateString();
        $this->requested_by = $voucher->requested_by;
        $this->notes = (string) $voucher->notes;
        $this->lines = $voucher->lines->map(fn ($l) => [
            'item_id' => (string) $l->item_id,
            'quantity' => (string) (float) $l->quantity,
            'machine_id' => (string) ($l->machine_id ?? ''),
        ])->all();
    }

    private function blankLine(): array
    {
        return ['item_id' => '', 'quantity' => '', 'machine_id' => ''];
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

    /** A machine belongs to the department it was picked for, so changing the department clears them. */
    public function updatedDepartmentId(): void
    {
        $this->lines = array_map(fn ($l) => [...$l, 'machine_id' => ''], $this->lines);
    }

    public function removeNewFile(int $index): void
    {
        unset($this->newFiles[$index]);
        $this->newFiles = array_values($this->newFiles);
    }

    public function removeAttachment(int $attachmentId): void
    {
        $voucher = OutwardVoucher::query()->findOrFail((int) $this->voucherId);
        Gate::authorize('update', $voucher);

        try {
            $voucher->attachments()->findOrFail($attachmentId)->delete();
        } catch (LogicException $e) {
            $this->toast()->error('Cannot remove', $e->getMessage())->send();
        }
    }

    public function save(): void
    {
        $voucher = $this->voucherId ? OutwardVoucher::query()->findOrFail($this->voucherId) : null;
        $voucher ? Gate::authorize('update', $voucher) : Gate::authorize('create', OutwardVoucher::class);

        $existing = $voucher ? $voucher->attachments()->count() : 0;

        $data = $this->validate([
            'department_id' => ['required', 'integer', $this->departmentRule($voucher)],
            'transaction_date' => ['required', 'date', 'before_or_equal:today'],
            'requested_by' => ['required', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.item_id' => ['required', 'integer', $this->itemRule()],
            'lines.*.quantity' => ['required', 'numeric', 'min:0.01', 'max:9999999999999.99'],
            'lines.*.machine_id' => ['nullable', 'integer', $this->machineRule()],
            'newFiles' => ['array', 'max:'.max(0, OutwardAttachment::MAX_FILES - $existing)],
            'newFiles.*' => [
                'file', 'max:'.OutwardAttachment::MAX_IMAGE_KB, 'mimetypes:'.implode(',', OutwardAttachment::MIMES), 'extensions:pdf,jpg,jpeg,png',
                // Pictures may be up to MAX_IMAGE_KB (they are shrunk); a PDF is stored as uploaded, so it keeps the lower limit.
                function (string $attribute, mixed $value, Closure $fail): void {
                    if ($value->getMimeType() === 'application/pdf' && $value->getSize() > OutwardAttachment::MAX_KB * 1024) {
                        $fail('A PDF may not exceed '.(OutwardAttachment::MAX_KB / 1024).' MB.');
                    }
                },
            ],
        ], [
            'lines.*.item_id.required' => 'Choose an item.',
            'lines.*.quantity.required' => 'Enter the quantity.',
            'newFiles.max' => 'A voucher may have at most '.OutwardAttachment::MAX_FILES.' attachments.',
            'newFiles.*.mimetypes' => 'Only PDF, JPG or PNG attachments are allowed.',
            'newFiles.*.extensions' => 'Only PDF, JPG or PNG attachments are allowed.',
            'newFiles.*.max' => 'A picture may not exceed '.(OutwardAttachment::MAX_IMAGE_KB / 1024).' MB.',
        ], ['department_id' => 'department', 'requested_by' => 'requested by', 'transaction_date' => 'issue date']);

        $header = [
            'department_id' => (int) $data['department_id'],
            'transaction_date' => $data['transaction_date'],
            'requested_by' => $data['requested_by'],
            'notes' => $data['notes'] ?: null,
        ];

        $voucher = DB::transaction(function () use ($voucher, $header, $data) {
            if ($voucher) {
                $voucher->update($header);
                $voucher->lines()->get()->each->delete();
            } else {
                $voucher = OutwardVoucher::create($header);
            }

            foreach ($data['lines'] as $line) {
                $voucher->lines()->create([
                    'item_id' => (int) $line['item_id'],
                    'quantity' => $line['quantity'],
                    'machine_id' => ($line['machine_id'] ?? '') !== '' ? (int) $line['machine_id'] : null,
                ]);
            }

            return $voucher;
        });

        $rejected = [];
        foreach ($this->newFiles as $file) {
            try {
                OutwardService::attachStored($voucher, $file->store('outward-attachments', OutwardAttachment::DISK), $file->getClientOriginalName(), Auth::user());
            } catch (StockException $e) {
                $rejected[] = $e->getMessage();
            }
        }

        $notice = fn ($toast) => $this->embedded ? $toast->send() : $toast->flash()->send();
        $notice($this->toast()->success('Draft saved', "{$voucher->code} has not changed stock yet. Post it when it is correct."));

        if ($rejected) {
            $notice($this->toast()->warning('Attachment rejected', implode(' ', array_unique($rejected))));
        }

        if ($this->embedded) {
            $this->dispatch('voucher-saved', kind: 'outward', id: $voucher->id);

            return;
        }

        $this->redirectRoute('sms.stock.outward.show', $voucher->id, navigate: true);
    }

    private function departmentRule(?OutwardVoucher $voucher): Closure
    {
        return function (string $attribute, $value, Closure $fail) use ($voucher) {
            if ($voucher && (int) $voucher->department_id === (int) $value) {
                return;
            }

            if (! Department::selectable()->whereKey($value)->exists()) {
                $fail('Select an active department.');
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

    private function machineRule(): Closure
    {
        return function (string $attribute, $value, Closure $fail) {
            if ($value !== null && $value !== '' && ! Machine::forDepartment((int) $this->department_id)->whereKey($value)->exists()) {
                $fail('This machine is not associated with the selected department.');
            }
        };
    }

    public function render(): View
    {
        $items = Item::selectable()->with('uom:id,name')->orderBy('name')->get(['id', 'code', 'name', 'uom_id']);
        $picked = collect($this->lines)->pluck('item_id')->filter()->map(fn ($id) => (int) $id)->unique()->all();

        return view('livewire.stock.outward-form', [
            'departments' => Department::selectable()->orderBy('name')->get(['id', 'code', 'name']),
            'machines' => $this->department_id !== '' ? Machine::forDepartment((int) $this->department_id)->orderBy('name')->get(['id', 'code', 'name']) : collect(),
            'itemOptions' => $items->map(fn ($i) => ['label' => "{$i->code} – {$i->name}", 'value' => (string) $i->id])->all(),
            'uoms' => $items->mapWithKeys(fn ($i) => [(string) $i->id => $i->uom?->name])->all(),
            'available' => $picked ? ItemBalance::query()->whereIn('item_id', $picked)->pluck('quantity', 'item_id')->all() : [],
            'attachments' => $this->voucherId ? (OutwardVoucher::query()->find($this->voucherId)?->attachments()->get() ?? collect()) : collect(),
        ]);
    }
}
