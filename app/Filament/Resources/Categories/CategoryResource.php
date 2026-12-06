<?php

namespace App\Filament\Resources\Categories;

use App\Enums\ApprovalStatus;
use App\Filament\Resources\Categories\Pages\ManageCategories;
use App\Models\Category;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class CategoryResource extends Resource
{
    protected static ?string $model = Category::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static string|\UnitEnum|null $navigationGroup = 'Master Management';

    protected static ?int $navigationSort = 20;

    /** Operators see approved categories plus their own submissions; Admin sees all. */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = Auth::user();

        if ($user?->isAdmin()) {
            return $query;
        }

        return $query->where(fn (Builder $q) => $q
            ->where('status', ApprovalStatus::Approved->value)
            ->orWhere('created_by', $user?->getKey()));
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required()->maxLength(100)->unique(ignoreRecord: true),
            Textarea::make('description')->maxLength(255)->rows(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->searchable()->sortable(),
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (ApprovalStatus $state): string => $state->label())
                    ->color(fn (ApprovalStatus $state): string => $state->color()),
                TextColumn::make('rejection_reason')->label('Rejection reason')->wrap()->placeholder('—'),
                IconColumn::make('is_active')->label('Active')->boolean(),
                TextColumn::make('creator.name')->label('Created by')->toggleable(),
                TextColumn::make('decider.name')->label('Decided by')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('decided_at')->dateTime('d M Y H:i')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('code')
            ->filters([
                SelectFilter::make('status')->options(collect(ApprovalStatus::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all()),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('submit')
                    ->label('Submit for approval')
                    ->icon(Heroicon::OutlinedPaperAirplane)
                    ->authorize('submit')
                    ->requiresConfirmation()
                    ->action(function (Category $record): void {
                        $record->submit(Auth::user());
                        Notification::make()->title('Submitted for Admin approval')->success()->send();
                    }),
                Action::make('approve')
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->color('success')
                    ->authorize('approve')
                    ->requiresConfirmation()
                    ->action(function (Category $record): void {
                        $record->approve(Auth::user());
                        Notification::make()->title('Category approved')->success()->send();
                    }),
                Action::make('reject')
                    ->icon(Heroicon::OutlinedXCircle)
                    ->color('danger')
                    ->authorize('reject')
                    ->schema([
                        Textarea::make('reason')->label('Rejection reason')->required()->maxLength(500),
                    ])
                    ->action(function (Category $record, array $data): void {
                        $record->reject(Auth::user(), $data['reason']);
                        Notification::make()->title('Category rejected')->success()->send();
                    }),
                Action::make('deactivate')
                    ->icon(Heroicon::OutlinedNoSymbol)
                    ->color('gray')
                    ->authorize('toggleActive')
                    ->requiresConfirmation()
                    ->visible(fn (Category $record): bool => $record->is_active)
                    ->action(fn (Category $record) => $record->setActive(false)),
                Action::make('activate')
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->color('gray')
                    ->authorize('toggleActive')
                    ->visible(fn (Category $record): bool => ! $record->is_active)
                    ->action(fn (Category $record) => $record->setActive(true)),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageCategories::route('/'),
        ];
    }
}
