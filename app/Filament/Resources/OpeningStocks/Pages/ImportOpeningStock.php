<?php

namespace App\Filament\Resources\OpeningStocks\Pages;

use App\Exceptions\StockException;
use App\Filament\Resources\OpeningStocks\OpeningStockResource;
use App\Services\OpeningStockImporter;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

/**
 * Upload -> validate -> preview -> create ONE draft voucher from the valid rows.
 * The preview is display-only: creating the draft re-reads and re-validates the stored file.
 */
class ImportOpeningStock extends Page implements HasSchemas
{
    use InteractsWithSchemas;

    protected static string $resource = OpeningStockResource::class;

    protected string $view = 'filament.resources.opening-stocks.pages.import-opening-stock';

    protected static ?string $title = 'Import Opening Stock';

    /** @var array<string, mixed> */
    public array $data = [];

    /** @var array{valid: array<int, array<string, mixed>>, errors: array<int, array<string, mixed>>}|null */
    public ?array $preview = null;

    public function mount(): void
    {
        abort_unless(OpeningStockResource::canCreate(), 403);

        $this->form->fill(['transaction_date' => now()->toDateString()]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                FileUpload::make('file')
                    ->label('CSV or Excel file')
                    ->disk('local')
                    ->directory('imports/opening-stock')
                    ->visibility('private')
                    ->acceptedFileTypes([
                        'text/csv', 'text/plain', 'application/csv',
                        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    ])
                    ->maxSize(2048)
                    ->maxFiles(1)
                    ->required(),
                DatePicker::make('transaction_date')->required()->maxDate(now()->toDateString())
                    ->helperText('May be backdated. The actual entry time is recorded automatically.'),
                Textarea::make('notes')->rows(2)->maxLength(1000),
            ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('template')
                ->label('Download template')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->action(function () {
                    $path = OpeningStockImporter::writeTemplate();

                    return response()->download($path, 'opening-stock-template.xlsx')->deleteFileAfterSend(true);
                }),
        ];
    }

    public function validateFile(): void
    {
        $this->form->validate();
        $this->preview = null;

        try {
            $this->preview = OpeningStockImporter::validate($this->readRows());
        } catch (StockException $e) {
            Notification::make()->title('Cannot read file')->body($e->getMessage())->danger()->send();
        }
    }

    public function createDraft(): void
    {
        $this->form->validate();

        try {
            // Re-read and re-validate on the server; the on-screen preview is never trusted.
            $result = OpeningStockImporter::validate($this->readRows());
            $voucher = OpeningStockImporter::createDraft(
                $result['valid'],
                $this->data['transaction_date'],
                $this->data['notes'] ?? null,
                Auth::user(),
                count($result['errors']),
            );
        } catch (StockException $e) {
            Notification::make()->title('Import failed')->body($e->getMessage())->danger()->send();

            return;
        }

        Storage::disk('local')->delete($this->storedFile());

        Notification::make()
            ->title('Draft created: '.$voucher->code)
            ->body(count($result['valid']).' row(s) imported, '.count($result['errors']).' rejected. Review the draft, then post it.')
            ->success()
            ->persistent()
            ->send();

        $this->redirect(OpeningStockResource::getUrl('view', ['record' => $voucher]));
    }

    /** @return array<int, array{row: int, item_code: string, quantity: string, total_value: string}> */
    private function readRows(): array
    {
        $stored = $this->storedFile();

        return OpeningStockImporter::parse(Storage::disk('local')->path($stored), pathinfo($stored, PATHINFO_EXTENSION));
    }

    /** The uploaded file's path, accepted only from our own import directory. */
    private function storedFile(): string
    {
        $file = $this->data['file'] ?? null;
        $file = is_array($file) ? (string) reset($file) : (string) $file;

        if (! str_starts_with($file, 'imports/opening-stock/') || str_contains($file, '..') || ! Storage::disk('local')->exists($file)) {
            throw new StockException('Upload a file first.');
        }

        return $file;
    }
}
