<?php

namespace App\Filament\Resources\Shared;

use App\Models\ReturnAttachment;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/** Lists the optional supporting files of a Department Return or Supplier Return. */
class ReturnAttachmentsRelationManager extends RelationManager
{
    protected static string $relationship = 'attachments';

    protected static ?string $title = 'Supporting files';

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('original_name')
            ->columns([
                TextColumn::make('original_name')->label('File'),
                TextColumn::make('size')->formatStateUsing(fn (int $state): string => number_format($state / 1024, 0).' KB'),
                TextColumn::make('created_at')->label('Uploaded')->dateTime('d M Y H:i'),
            ])
            ->emptyStateHeading('No supporting files')
            ->emptyStateDescription('Attachments are optional for returns.')
            ->recordActions([
                Action::make('download')->label('Open')->icon(Heroicon::OutlinedArrowDownTray)
                    ->url(fn (ReturnAttachment $record): string => route('return-attachments.show', $record))
                    ->openUrlInNewTab(),
                DeleteAction::make()
                    ->visible(fn (ReturnAttachment $record): bool => Auth::user()->can('update', $record->attachable)),
            ]);
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return true;
    }
}
