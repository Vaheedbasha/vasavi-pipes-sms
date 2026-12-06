<?php

namespace App\Filament\Resources\Machines;

use App\Filament\Resources\Machines\Pages\ManageMachines;
use App\Models\Machine;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class MachineResource extends Resource
{
    protected static ?string $model = Machine::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|\UnitEnum|null $navigationGroup = 'Master Management';

    protected static ?int $navigationSort = 40;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required()->maxLength(100)->unique(ignoreRecord: true),
            Select::make('departments')
                ->relationship('departments', 'name', fn (Builder $query) => $query->where('is_active', true))
                ->multiple()
                ->preload()
                ->required()
                ->helperText('A machine can be shared by several departments.')
                // Saved through the model so the change is validated and audited.
                ->saveRelationshipsUsing(fn (Machine $record, $state) => $record->syncDepartments((array) $state)),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('departments'))
            ->columns([
                TextColumn::make('code')->searchable()->sortable(),
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('departments.name')->badge()->label('Departments'),
                IconColumn::make('is_active')->label('Active')->boolean()->sortable(),
            ])
            ->defaultSort('code')
            ->filters([
                TernaryFilter::make('is_active')->label('Active'),
                SelectFilter::make('department')
                    ->relationship('departments', 'name'),
            ])
            ->recordActions([ActionGroup::make([
                EditAction::make(),
                Action::make('deactivate')
                    ->icon(Heroicon::OutlinedNoSymbol)->color('gray')
                    ->authorize('update')->requiresConfirmation()
                    ->visible(fn (Machine $record): bool => $record->is_active)
                    ->action(fn (Machine $record) => $record->setActive(false)),
                Action::make('activate')
                    ->icon(Heroicon::OutlinedCheckCircle)->color('gray')
                    ->authorize('update')
                    ->visible(fn (Machine $record): bool => ! $record->is_active)
                    ->action(fn (Machine $record) => $record->setActive(true)),
            ])]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageMachines::route('/')];
    }
}
