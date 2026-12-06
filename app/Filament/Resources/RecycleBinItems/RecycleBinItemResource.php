<?php

namespace App\Filament\Resources\RecycleBinItems;

use App\Filament\Resources\RecycleBinItems\Pages\ListRecycleBinItems;
use App\Models\RecycleBinItem;
use App\Services\RecycleBin;
use App\Services\StockException;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;

class RecycleBinItemResource extends Resource
{
    protected static ?string $model = RecycleBinItem::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTrash;

    protected static string|\UnitEnum|null $navigationGroup = 'Administration & Control';

    protected static ?string $modelLabel = 'deleted draft';

    protected static ?string $pluralModelLabel = 'Recycle Bin';

    protected static ?int $navigationSort = 40;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $count = RecycleBinItem::query()->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('deleted_at', 'desc')
            ->columns([
                TextColumn::make('label')->label('Voucher')->searchable()->weight('semibold'),
                TextColumn::make('entity_type')->label('Type')->formatStateUsing(fn ($state) => str(class_basename($state))->headline()->toString())->badge()->color('gray'),
                TextColumn::make('payload.lines')->label('Lines')->formatStateUsing(fn ($state, RecycleBinItem $r) => (string) count($r->payload['lines'] ?? [])),
                TextColumn::make('deleter.name')->label('Deleted by')->placeholder('—'),
                TextColumn::make('deleted_at')->label('Deleted')->dateTime('d M Y H:i')->sortable(),
            ])
            ->recordActions([
                Action::make('restore')->label('Restore')->icon('heroicon-o-arrow-uturn-left')->color('success')->requiresConfirmation()
                    ->action(function (RecycleBinItem $record) {
                        try {
                            RecycleBin::restore($record, Auth::user());
                            Notification::make()->success()->title("{$record->label} restored as a draft")->send();
                        } catch (StockException $e) {
                            Notification::make()->danger()->title('Cannot restore')->body($e->getMessage())->send();
                        }
                    }),
                Action::make('destroy')->label('Delete permanently')->icon('heroicon-o-x-circle')->color('danger')->requiresConfirmation()
                    ->modalDescription('This permanently removes the snapshot and cannot be undone.')
                    ->action(function (RecycleBinItem $record) {
                        RecycleBin::destroy($record, Auth::user());
                        Notification::make()->success()->title('Deleted permanently')->send();
                    }),
            ])
            ->emptyStateHeading('Recycle Bin is empty')
            ->emptyStateDescription('Deleted draft vouchers appear here.');
    }

    public static function getPages(): array
    {
        return ['index' => ListRecycleBinItems::route('/')];
    }
}
