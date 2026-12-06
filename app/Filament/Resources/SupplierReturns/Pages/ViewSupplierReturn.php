<?php

namespace App\Filament\Resources\SupplierReturns\Pages;

use App\Exceptions\StockException;
use App\Filament\Resources\SupplierReturns\SupplierReturnResource;
use App\Models\SupplierReturn;
use App\Services\SupplierReturnService;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;

class ViewSupplierReturn extends ViewRecord
{
    protected static string $resource = SupplierReturnResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
            Action::make('submit')->label('Submit for approval')->icon(Heroicon::OutlinedPaperAirplane)->color('primary')
                ->authorize('submit')->requiresConfirmation()
                ->modalDescription('The quantities are held against the original Inward and the Admin is asked to approve. Stock does not change yet.')
                ->action(fn (SupplierReturn $record) => $this->run(fn () => SupplierReturnService::submit($record, Auth::user()), 'Submitted for approval')),
            Action::make('approve')->label('Approve return')->icon(Heroicon::OutlinedCheckBadge)->color('success')
                ->authorize('approve')->requiresConfirmation()
                ->modalDescription('Approval does not deduct stock. A Stores Operator posts the return after the material physically leaves the factory.')
                ->action(fn (SupplierReturn $record) => $this->run(fn () => SupplierReturnService::approve($record, Auth::user()), 'Return approved')),
            Action::make('reject')->icon(Heroicon::OutlinedXCircle)->color('danger')
                ->authorize('reject')
                ->schema([Textarea::make('reason')->label('Rejection reason')->required()->maxLength(500)])
                ->modalDescription('Stock stays unchanged. A rejected return is final; raise a new one if needed.')
                ->action(fn (SupplierReturn $record, array $data) => $this->run(fn () => SupplierReturnService::reject($record, Auth::user(), $data['reason']), 'Return rejected')),
            Action::make('post')->label('Post return (dispatched)')->icon(Heroicon::OutlinedTruck)->color('success')
                ->authorize('post')
                ->schema([DatePicker::make('dispatch_date')->label('Dispatch date')->default(now()->toDateString())->required()->maxDate(now()->toDateString())])
                ->modalHeading('Post this return?')
                ->modalDescription('Only post after the material has physically left the factory. This deducts the quantities from stock at their original Inward cost.')
                ->action(fn (SupplierReturn $record, array $data) => $this->run(fn () => SupplierReturnService::post($record, Auth::user(), $data['dispatch_date']), 'Return posted')),
            Action::make('reverse')->icon(Heroicon::OutlinedArrowUturnLeft)->color('danger')
                ->authorize('reverse')
                ->schema([Textarea::make('reason')->required()->maxLength(500)])
                ->modalDescription('Puts the dispatched quantities back in stock at their original value and keeps the posted return visible.')
                ->action(fn (SupplierReturn $record, array $data) => $this->run(fn () => SupplierReturnService::reverse($record, Auth::user(), $data['reason']), 'Return reversed')),
        ];
    }

    private function run(callable $operation, string $success): void
    {
        try {
            $operation();
        } catch (StockException $e) {
            Notification::make()->title('Could not complete')->body($e->getMessage())->danger()->send();

            return;
        }

        Notification::make()->title($success)->success()->send();
        $this->refreshFormData(['status', 'decided_at', 'rejection_reason', 'dispatch_date']);
        $this->record->refresh();
    }

    /** Defence in depth: monetary values are not even placed in the Operator's page state. */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        if (! Auth::user()->isAdmin()) {
            foreach ($data['lines'] ?? [] as $key => $line) {
                unset($data['lines'][$key]['unit_cost'], $data['lines'][$key]['return_value']);
            }
        }

        return $data;
    }
}
