<?php

namespace App\Filament\Resources\AuditLogs;

use App\Filament\Resources\AuditLogs\Pages\ListAuditLogs;
use App\Models\AuditLog;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Read-only, Admin-only audit trail with filters. Entries are append-only at the model level. */
class AuditLogResource extends Resource
{
    protected static ?string $model = AuditLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|\UnitEnum|null $navigationGroup = 'Administration & Control';

    protected static ?string $modelLabel = 'audit entry';

    protected static ?string $pluralModelLabel = 'Audit Trail';

    protected static ?int $navigationSort = 30;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        $json = fn ($state): string => $state ? json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '—';

        return $schema->components([
            TextEntry::make('created_at')->label('When')->dateTime('d M Y H:i:s'),
            TextEntry::make('actor_label')->label('User')->placeholder('System'),
            TextEntry::make('action'),
            TextEntry::make('subject_type')->label('Record')->formatStateUsing(fn ($state, AuditLog $r) => $state ? class_basename($state).' #'.$r->subject_id : '—'),
            TextEntry::make('ip_address')->label('IP address')->placeholder('—'),
            TextEntry::make('before')->label('Before')->formatStateUsing($json)->columnSpanFull()->extraAttributes(['class' => 'whitespace-pre-wrap font-mono text-xs']),
            TextEntry::make('after')->label('After')->formatStateUsing($json)->columnSpanFull()->extraAttributes(['class' => 'whitespace-pre-wrap font-mono text-xs']),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime('d M Y H:i')->sortable(),
                TextColumn::make('actor_label')->label('User')->searchable()->placeholder('System'),
                TextColumn::make('action')->badge()->searchable()
                    ->color(fn (string $state): string => match (true) {
                        str_contains($state, 'reversed'), str_contains($state, 'rejected'), str_contains($state, 'deleted'), str_contains($state, 'disabled') => 'danger',
                        str_contains($state, 'posted'), str_contains($state, 'approved'), str_contains($state, 'restored') => 'success',
                        str_contains($state, 'exported'), str_contains($state, 'backup') => 'info',
                        default => 'gray',
                    }),
                TextColumn::make('subject_type')->label('Record')
                    ->formatStateUsing(fn ($state, AuditLog $r) => $state ? class_basename($state).' #'.$r->subject_id : '—'),
                TextColumn::make('ip_address')->label('IP')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('action')->searchable()
                    ->options(fn () => AuditLog::query()->distinct()->orderBy('action')->pluck('action', 'action')->all()),
                SelectFilter::make('actor_id')->label('User')->searchable()
                    ->options(fn () => AuditLog::query()->whereNotNull('actor_label')->distinct()->orderBy('actor_label')->pluck('actor_label', 'actor_id')->all()),
                Filter::make('period')->label('Period')
                    ->schema([DatePicker::make('from'), DatePicker::make('to')])->columns(2)
                    ->query(fn (Builder $q, array $data): Builder => $q
                        ->when($data['from'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', $v.' 00:00:00'))
                        ->when($data['to'] ?? null, fn ($q, $v) => $q->where('created_at', '<=', $v.' 23:59:59'))),
            ])
            ->recordActions([ViewAction::make()->slideOver()])
            ->paginated([25, 50, 100]);
    }

    public static function getPages(): array
    {
        return ['index' => ListAuditLogs::route('/')];
    }
}
