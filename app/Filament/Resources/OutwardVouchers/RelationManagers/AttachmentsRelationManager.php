<?php

namespace App\Filament\Resources\OutwardVouchers\RelationManagers;

use App\Models\OutwardAttachment;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class AttachmentsRelationManager extends RelationManager
{
    protected static string $relationship = 'attachments';

    protected static ?string $title = 'Attachments';

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('original_name')
            ->columns([
                TextColumn::make('original_name')->label('File'),
                TextColumn::make('size')->formatStateUsing(fn (int $state): string => number_format($state / 1024, 0).' KB'),
                TextColumn::make('created_at')->label('Uploaded')->dateTime('d M Y H:i'),
            ])
            ->emptyStateHeading('No attachment yet')
            ->emptyStateDescription('At least one attachment is needed before this voucher can be posted.')
            ->recordActions([
                Action::make('download')->label('Open')->icon(Heroicon::OutlinedArrowDownTray)
                    ->url(fn (OutwardAttachment $record): string => route('outward-attachments.show', $record))
                    ->openUrlInNewTab(),
                DeleteAction::make()
                    ->visible(fn (OutwardAttachment $record): bool => Auth::user()->can('update', $record->outwardVoucher)),
            ]);
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return true;
    }
}
