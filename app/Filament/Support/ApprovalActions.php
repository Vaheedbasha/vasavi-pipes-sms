<?php

namespace App\Filament\Support;

use App\Enums\ApprovalStatus;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/** Shared table pieces for approval-workflow masters. Authorization is enforced by the model policy. */
class ApprovalActions
{
    public static function statusColumn(): TextColumn
    {
        return TextColumn::make('status')
            ->badge()
            ->formatStateUsing(fn (ApprovalStatus $state): string => $state->label())
            ->color(fn (ApprovalStatus $state): string => $state->color());
    }

    /** @return array<int, string> value => label */
    public static function statusOptions(): array
    {
        return collect(ApprovalStatus::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }

    /** @return array<int, Action> */
    public static function make(string $noun): array
    {
        return [
            Action::make('submit')
                ->label('Submit for approval')
                ->icon(Heroicon::OutlinedPaperAirplane)
                ->authorize('submit')
                ->requiresConfirmation()
                ->action(function (Model $record) use ($noun): void {
                    $record->submit(Auth::user());
                    Notification::make()->title("{$noun} submitted for Admin approval")->success()->send();
                }),
            Action::make('approve')
                ->icon(Heroicon::OutlinedCheckCircle)
                ->color('success')
                ->authorize('approve')
                ->requiresConfirmation()
                ->action(function (Model $record) use ($noun): void {
                    $record->approve(Auth::user());
                    Notification::make()->title("{$noun} approved")->success()->send();
                }),
            Action::make('reject')
                ->icon(Heroicon::OutlinedXCircle)
                ->color('danger')
                ->authorize('reject')
                ->schema([
                    Textarea::make('reason')->label('Rejection reason')->required()->maxLength(500),
                ])
                ->action(function (Model $record, array $data) use ($noun): void {
                    $record->reject(Auth::user(), $data['reason']);
                    Notification::make()->title("{$noun} rejected")->success()->send();
                }),
            Action::make('deactivate')
                ->icon(Heroicon::OutlinedNoSymbol)
                ->color('gray')
                ->authorize('toggleActive')
                ->requiresConfirmation()
                ->visible(fn (Model $record): bool => $record->is_active)
                ->action(fn (Model $record) => $record->setActive(false)),
            Action::make('activate')
                ->icon(Heroicon::OutlinedCheckCircle)
                ->color('gray')
                ->authorize('toggleActive')
                ->visible(fn (Model $record): bool => ! $record->is_active)
                ->action(fn (Model $record) => $record->setActive(true)),
        ];
    }
}
