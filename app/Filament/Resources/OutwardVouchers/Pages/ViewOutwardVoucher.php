<?php

namespace App\Filament\Resources\OutwardVouchers\Pages;

use App\Exceptions\StockException;
use App\Filament\Resources\OutwardVouchers\OutwardVoucherResource;
use App\Models\OutwardVoucher;
use App\Services\OutwardService;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;

class ViewOutwardVoucher extends ViewRecord
{
    protected static string $resource = OutwardVoucherResource::class;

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
                ->modalHeading('Post this Outward?')
                ->modalDescription('This issues the quantities from stock and fixes their value at the current average cost. A posted voucher cannot be edited; corrections need an Admin reversal.')
                ->action(function (OutwardVoucher $record): void {
                    try {
                        OutwardService::post($record, Auth::user());
                    } catch (StockException $e) {
                        Notification::make()->title('Could not post')->body($e->getMessage())->danger()->send();

                        return;
                    }

                    Notification::make()->title('Outward posted')->success()->send();
                    $this->refreshFormData(['status', 'posted_at']);
                }),
            Action::make('reverse')
                ->icon(Heroicon::OutlinedArrowUturnLeft)
                ->color('danger')
                ->authorize('reverse')
                ->schema([Textarea::make('reason')->required()->maxLength(500)])
                ->modalDescription('Returns the issued quantities to stock at their original issue value and keeps the original voucher visible.')
                ->action(function (OutwardVoucher $record, array $data): void {
                    try {
                        OutwardService::reverse($record, Auth::user(), $data['reason']);
                    } catch (StockException $e) {
                        Notification::make()->title('Could not reverse')->body($e->getMessage())->danger()->send();

                        return;
                    }

                    Notification::make()->title('Outward reversed')->success()->send();
                    $this->refreshFormData(['status']);
                }),
        ];
    }

    /** Defence in depth: monetary values are not even placed in the Operator's page state. */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        if (! Auth::user()->isAdmin()) {
            foreach ($data['lines'] ?? [] as $key => $line) {
                unset($data['lines'][$key]['unit_cost'], $data['lines'][$key]['issue_value']);
            }
        }

        return $data;
    }
}
