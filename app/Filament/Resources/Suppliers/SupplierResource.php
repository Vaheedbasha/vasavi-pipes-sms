<?php

namespace App\Filament\Resources\Suppliers;

use App\Filament\Resources\Suppliers\Pages\ManageSuppliers;
use App\Filament\Support\ApprovalActions;
use App\Models\Supplier;
use BackedEnum;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class SupplierResource extends Resource
{
    protected static ?string $model = Supplier::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static string|\UnitEnum|null $navigationGroup = 'Master Management';

    protected static ?int $navigationSort = 50;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->visibleTo(Auth::user());
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Supplier name')->required()->maxLength(150)->unique(ignoreRecord: true),
            TextInput::make('contact_person')->required()->maxLength(100),
            TextInput::make('phone')->required()->tel()->maxLength(20)
                ->regex('/^\+?[0-9][0-9 \-]{5,18}[0-9]$/')
                ->validationMessages(['regex' => 'Enter a valid phone number.']),
            TextInput::make('email')->email()->maxLength(150),
            Textarea::make('address')->required()->maxLength(500)->rows(3),
            TextInput::make('gstin')->label('GSTIN')->maxLength(15)
                ->dehydrateStateUsing(fn (?string $state) => filled($state) ? strtoupper(trim($state)) : null)
                ->rule(fn () => function (string $attribute, $value, \Closure $fail) {
                    if (filled($value) && ! preg_match(Supplier::GSTIN_PATTERN, strtoupper(trim($value)))) {
                        $fail('Enter a valid 15-character GSTIN.');
                    }
                })
                ->unique(ignoreRecord: true, modifyRuleUsing: fn ($rule) => $rule),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->searchable()->sortable(),
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('contact_person')->searchable(),
                TextColumn::make('phone')->searchable(),
                TextColumn::make('gstin')->label('GSTIN')->searchable()->placeholder('—')->toggleable(),
                ApprovalActions::statusColumn(),
                TextColumn::make('rejection_reason')->label('Rejection reason')->wrap()->placeholder('—'),
                IconColumn::make('is_active')->label('Active')->boolean(),
                TextColumn::make('creator.name')->label('Created by')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('code')
            ->filters([SelectFilter::make('status')->options(ApprovalActions::statusOptions())])
            ->recordActions([ActionGroup::make([EditAction::make(), ...ApprovalActions::make('Supplier')])]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageSuppliers::route('/')];
    }
}
