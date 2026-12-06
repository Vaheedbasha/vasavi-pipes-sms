<?php

namespace App\Filament\Resources\Departments;

use App\Filament\Resources\Departments\Pages\ManageDepartments;
use App\Models\Department;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class DepartmentResource extends Resource
{
    protected static ?string $model = Department::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static string|\UnitEnum|null $navigationGroup = 'Master Management';

    protected static ?int $navigationSort = 30;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required()->maxLength(100)->unique(ignoreRecord: true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->searchable()->sortable(),
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('machines_count')->counts('machines')->label('Machines'),
                IconColumn::make('is_active')->label('Active')->boolean()->sortable(),
            ])
            ->defaultSort('code')
            ->filters([TernaryFilter::make('is_active')->label('Active')])
            ->recordActions([ActionGroup::make([
                EditAction::make(),
                Action::make('deactivate')
                    ->icon(Heroicon::OutlinedNoSymbol)->color('gray')
                    ->authorize('update')->requiresConfirmation()
                    ->visible(fn (Department $record): bool => $record->is_active)
                    ->action(fn (Department $record) => $record->setActive(false)),
                Action::make('activate')
                    ->icon(Heroicon::OutlinedCheckCircle)->color('gray')
                    ->authorize('update')
                    ->visible(fn (Department $record): bool => ! $record->is_active)
                    ->action(fn (Department $record) => $record->setActive(true)),
            ])]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageDepartments::route('/')];
    }
}
