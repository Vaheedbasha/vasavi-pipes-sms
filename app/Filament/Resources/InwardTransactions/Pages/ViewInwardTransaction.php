<?php

namespace App\Filament\Resources\InwardTransactions\Pages;

use App\Exceptions\StockException;
use App\Filament\Resources\InwardTransactions\InwardTransactionResource;
use App\Models\InwardTransaction;
use App\Services\InwardService;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;

class ViewInwardTransaction extends ViewRecord
{
    protected static string $resource = InwardTransactionResource::class;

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
                ->modalHeading('Post this Inward?')
                ->modalDescription('This adds the quantities to stock and updates the weighted average cost. A posted voucher cannot be edited; corrections need an Admin reversal.')
                ->action(function (InwardTransaction $record): void {
                    try {
                        InwardService::post($record, Auth::user());
                    } catch (StockException $e) {
                        Notification::make()->title('Could not post')->body($e->getMessage())->danger()->send();

                        return;
                    }

                    Notification::make()->title('Inward posted')->success()->send();
                    $this->refreshFormData(['status', 'posted_at']);
                }),
            Action::make('reverse')
                ->icon(Heroicon::OutlinedArrowUturnLeft)
                ->color('danger')
                ->authorize('reverse')
                ->schema([Textarea::make('reason')->required()->maxLength(500)])
                ->modalDescription('Books opposite ledger entries and keeps the original visible. Blocked if later movements exist for any item.')
                ->action(function (InwardTransaction $record, array $data): void {
                    try {
                        InwardService::reverse($record, Auth::user(), $data['reason']);
                    } catch (StockException $e) {
                        Notification::make()->title('Could not reverse')->body($e->getMessage())->danger()->send();

                        return;
                    }

                    Notification::make()->title('Inward reversed')->success()->send();
                    $this->refreshFormData(['status']);
                }),
        ];
    }

    /** Defence in depth: monetary values are not even placed in the Operator's page state. */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        if (! Auth::user()->isAdmin()) {
            unset($data['invoice_total']);
            foreach ($data['lines'] ?? [] as $key => $line) {
                unset($data['lines'][$key]['line_total'], $data['lines'][$key]['unit_cost']);
            }
        }

        return $data;
    }
}
