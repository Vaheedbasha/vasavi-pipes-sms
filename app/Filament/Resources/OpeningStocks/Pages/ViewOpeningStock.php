<?php

namespace App\Filament\Resources\OpeningStocks\Pages;

use App\Exceptions\StockException;
use App\Filament\Resources\OpeningStocks\OpeningStockResource;
use App\Models\OpeningStock;
use App\Services\OpeningStockService;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;

class ViewOpeningStock extends ViewRecord
{
    protected static string $resource = OpeningStockResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
            Action::make('post')
                ->label('Post to stock')
                ->icon(Heroicon::OutlinedCheckBadge)
                ->color('success')
                ->authorize('post')
                ->requiresConfirmation()
                ->modalHeading('Post Opening Stock?')
                ->modalDescription('This changes stock quantity and valuation and cannot be edited afterwards. Corrections need an Admin reversal.')
                ->action(function (OpeningStock $record): void {
                    try {
                        OpeningStockService::post($record, Auth::user());
                    } catch (StockException $e) {
                        Notification::make()->title('Could not post')->body($e->getMessage())->danger()->send();

                        return;
                    }

                    Notification::make()->title('Opening Stock posted')->success()->send();
                    $this->refreshFormData(['status', 'posted_at']);
                }),
            Action::make('reverse')
                ->icon(Heroicon::OutlinedArrowUturnLeft)
                ->color('danger')
                ->authorize('reverse')
                ->schema([Textarea::make('reason')->required()->maxLength(500)])
                ->modalDescription('Books an opposite ledger entry and keeps the original visible. Blocked if later movements exist.')
                ->action(function (OpeningStock $record, array $data): void {
                    try {
                        OpeningStockService::reverse($record, Auth::user(), $data['reason']);
                    } catch (StockException $e) {
                        Notification::make()->title('Could not reverse')->body($e->getMessage())->danger()->send();

                        return;
                    }

                    Notification::make()->title('Opening Stock reversed')->success()->send();
                    $this->refreshFormData(['status']);
                }),
        ];
    }

    /** Defence in depth: monetary values are not even placed in the Operator's page state. */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        if (! Auth::user()->isAdmin()) {
            foreach ($data['lines'] ?? [] as $key => $line) {
                unset($data['lines'][$key]['total_value'], $data['lines'][$key]['unit_cost']);
            }
        }

        return $data;
    }
}
