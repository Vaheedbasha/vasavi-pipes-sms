<?php

namespace App\Filament\Resources\StockVerifications\Pages;

use App\Exceptions\StockException;
use App\Filament\Resources\StockVerifications\StockVerificationResource;
use App\Models\StockVerification;
use App\Services\StockVerificationService;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;

class ViewStockVerification extends ViewRecord
{
    protected static string $resource = StockVerificationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
            $this->decision('submit', 'Submit for approval', Heroicon::OutlinedPaperAirplane, 'primary')
                ->modalHeading('Submit this count?')
                ->modalDescription('The system quantities are recorded now. Stock does not change until an Admin approves. You cannot edit the count after submitting.')
                ->action(fn (StockVerification $record) => $this->run(fn () => StockVerificationService::submit($record, Auth::user()), 'Submitted for approval')),
            $this->decision('approve', 'Approve & post adjustment', Heroicon::OutlinedCheckBadge, 'success')
                ->modalHeading('Approve and post the adjustment?')
                ->modalDescription('Each difference is booked to stock now, at the current average cost. This cannot be undone except by a new adjustment.')
                ->action(fn (StockVerification $record) => $this->run(fn () => StockVerificationService::approve($record, Auth::user()), 'Adjustment posted')),
            Action::make('reject')
                ->icon(Heroicon::OutlinedXCircle)
                ->color('danger')
                ->authorize('reject')
                ->schema([Textarea::make('reason')->label('Rejection reason')->required()->maxLength(500)])
                ->modalDescription('Stock stays unchanged. A rejected count is final; enter a new count if needed.')
                ->action(fn (StockVerification $record, array $data) => $this->run(fn () => StockVerificationService::reject($record, Auth::user(), $data['reason']), 'Verification rejected')),
        ];
    }

    private function decision(string $name, string $label, Heroicon $icon, string $color): Action
    {
        return Action::make($name)->label($label)->icon($icon)->color($color)->authorize($name)->requiresConfirmation();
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
        $this->refreshFormData(['status', 'decided_at', 'rejection_reason']);
        $this->record->refresh();
    }

    /** Defence in depth: monetary values are not even placed in the Operator's page state. */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        if (! Auth::user()->isAdmin()) {
            foreach ($data['lines'] ?? [] as $key => $line) {
                unset($data['lines'][$key]['adjustment_value']);
            }
        }

        return $data;
    }
}
