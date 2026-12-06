<?php

namespace App\Filament\Resources\DepartmentReturns\Pages;

use App\Exceptions\StockException;
use App\Filament\Resources\DepartmentReturns\DepartmentReturnResource;
use App\Models\DepartmentReturn;
use App\Services\DepartmentReturnService;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;

class ViewDepartmentReturn extends ViewRecord
{
    protected static string $resource = DepartmentReturnResource::class;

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
                ->modalHeading('Post this return?')
                ->modalDescription('Only the accepted quantities return to usable stock, at their original Outward value. Rejected quantities do not. A posted return cannot be edited; corrections need an Admin reversal.')
                ->action(function (DepartmentReturn $record): void {
                    try {
                        DepartmentReturnService::post($record, Auth::user());
                    } catch (StockException $e) {
                        Notification::make()->title('Could not post')->body($e->getMessage())->danger()->send();

                        return;
                    }

                    Notification::make()->title('Return posted')->success()->send();
                    $this->refreshFormData(['status', 'posted_at']);
                }),
            Action::make('reverse')
                ->icon(Heroicon::OutlinedArrowUturnLeft)
                ->color('danger')
                ->authorize('reverse')
                ->schema([Textarea::make('reason')->required()->maxLength(500)])
                ->modalDescription('Takes the accepted quantities back out of stock and keeps the original return visible. Blocked if later movements exist for any item.')
                ->action(function (DepartmentReturn $record, array $data): void {
                    try {
                        DepartmentReturnService::reverse($record, Auth::user(), $data['reason']);
                    } catch (StockException $e) {
                        Notification::make()->title('Could not reverse')->body($e->getMessage())->danger()->send();

                        return;
                    }

                    Notification::make()->title('Return reversed')->success()->send();
                    $this->refreshFormData(['status']);
                }),
        ];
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
