<?php

namespace App\Livewire\Stock;

use App\Exceptions\StockException;
use App\Models\OpeningStock;
use App\Services\OpeningStockImporter;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use TallStackUi\Traits\Interactions;

/**
 * Upload, validate, preview, then create ONE draft voucher from the valid rows.
 * The preview is display-only: creating the draft re-reads and re-validates the stored file.
 */
#[Layout('layouts.app', ['crumbs' => [['Stock Management'], ['Opening Stock'], ['Import']]])]
#[Title('Import Opening Stock')]
class OpeningStockImport extends Component
{
    use Interactions;
    use WithFileUploads;

    public $file = null;

    public string $transaction_date = '';

    public string $notes = '';

    /** @var array{valid: array<int, array<string, mixed>>, errors: array<int, array<string, mixed>>}|null */
    public ?array $preview = null;

    /** Path (on the private disk) of the file that was validated; only paths we created are accepted. */
    public string $storedPath = '';

    public function mount(): void
    {
        Gate::authorize('create', OpeningStock::class);
        $this->transaction_date = now()->toDateString();
    }

    public function updatedFile(): void
    {
        $this->preview = null;
        $this->resetErrorBag('file');
    }

    public function downloadTemplate()
    {
        Gate::authorize('create', OpeningStock::class);

        return response()->download(OpeningStockImporter::writeTemplate(), 'opening-stock-template.xlsx')->deleteFileAfterSend(true);
    }

    public function validateFile(): void
    {
        Gate::authorize('create', OpeningStock::class);
        $this->validate($this->rules(), [], ['file' => 'file', 'transaction_date' => 'date']);

        $this->discardStored();
        $this->storedPath = $this->file->store('imports/opening-stock', 'local');

        try {
            $this->preview = OpeningStockImporter::validate($this->readRows());
        } catch (StockException $e) {
            $this->preview = null;
            $this->discardStored();
            $this->toast()->error('Cannot read file', $e->getMessage())->send();
        }
    }

    public function createDraft(): void
    {
        Gate::authorize('create', OpeningStock::class);
        $this->validate(['transaction_date' => $this->rules()['transaction_date'], 'notes' => $this->rules()['notes']], [], ['transaction_date' => 'date']);

        try {
            // Re-read and re-validate on the server; the on-screen preview is never trusted.
            $result = OpeningStockImporter::validate($this->readRows());
            $voucher = OpeningStockImporter::createDraft(
                $result['valid'],
                $this->transaction_date,
                $this->notes ?: null,
                Auth::user(),
                count($result['errors']),
            );
        } catch (StockException $e) {
            $this->toast()->error('Import failed', $e->getMessage())->send();

            return;
        }

        $this->discardStored();
        $this->toast()->success('Draft created: '.$voucher->code, count($result['valid']).' row(s) imported, '.count($result['errors']).' rejected. Review the draft, then post it.')->flash()->send();
        $this->redirectRoute('sms.stock.opening.show', $voucher->id, navigate: true);
    }

    /** @return array<string, mixed> */
    protected function rules(): array
    {
        return [
            'file' => ['required', 'file', 'max:2048', 'extensions:csv,xlsx'],
            'transaction_date' => ['required', 'date', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** @return array<int, array{row: int, item_code: string, quantity: string, total_value: string}> */
    private function readRows(): array
    {
        $stored = $this->storedPath;

        if (! str_starts_with($stored, 'imports/opening-stock/') || str_contains($stored, '..') || ! Storage::disk('local')->exists($stored)) {
            throw new StockException('Upload a file first.');
        }

        return OpeningStockImporter::parse(Storage::disk('local')->path($stored), pathinfo($stored, PATHINFO_EXTENSION));
    }

    private function discardStored(): void
    {
        if ($this->storedPath !== '' && str_starts_with($this->storedPath, 'imports/opening-stock/') && ! str_contains($this->storedPath, '..')) {
            Storage::disk('local')->delete($this->storedPath);
        }

        $this->storedPath = '';
    }

    public function render(): View
    {
        return view('livewire.stock.opening-stock-import');
    }
}
