<?php

namespace App\Filament\Resources\Items;

use App\Filament\Resources\Items\Pages\ManageItems;
use App\Filament\Support\ApprovalActions;
use App\Models\Category;
use App\Models\Item;
use App\Models\Uom;
use BackedEnum;
use Closure;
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
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Unique;

class ItemResource extends Resource
{
    protected static ?string $model = Item::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static string|\UnitEnum|null $navigationGroup = 'Master Management';

    protected static ?int $navigationSort = 60;

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->visibleTo(Auth::user())->with(['category', 'uom']);

        // Operators get the quantity only; cost/value columns are never loaded for them.
        return $query->with(['balance' => fn ($q) => Auth::user()?->isAdmin() ? $q : $q->select('item_id', 'quantity')]);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Item name')->required()->maxLength(150)
                ->unique(
                    ignoreRecord: true,
                    modifyRuleUsing: fn (Unique $rule, $get) => $rule->where('category_id', $get('category_id')),
                )
                ->validationMessages(['unique' => 'An item with this name already exists in the selected category.']),
            Select::make('category_id')->label('Category')
                ->options(fn () => Category::selectable()->orderBy('name')->pluck('name', 'id'))
                ->searchable()->required()
                ->rules([static::unchangedOrSelectable(Category::class, 'category_id')]),
            Select::make('uom_id')->label('UOM')
                ->options(fn () => Uom::selectable()->orderBy('name')->pluck('name', 'id'))
                ->required()
                // C7: fixed once the item has stock movements.
                ->disabled(fn (?Item $record): bool => (bool) $record?->hasStockMovements())
                ->dehydrated(fn (?Item $record): bool => ! $record?->hasStockMovements())
                ->helperText('One fixed UOM per item; it cannot change after stock movements exist.')
                ->rules([static::unchangedOrSelectable(Uom::class, 'uom_id')]),
            TextInput::make('min_stock')->label('Minimum stock (reorder level)')
                ->numeric()->minValue(0)->maxValue(999999999999)->default(0)->required(),
        ]);
    }

    /** Accept only approved/active records, unless the value is the one already saved on the record. */
    private static function unchangedOrSelectable(string $modelClass, string $column): Closure
    {
        return fn (?Model $record): Closure => function (string $attribute, $value, Closure $fail) use ($modelClass, $column, $record) {
            if ($record && (int) $record->getOriginal($column) === (int) $value) {
                return;
            }

            if (! $modelClass::selectable()->whereKey($value)->exists()) {
                $fail('The selected value is not available.');
            }
        };
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->searchable()->sortable(),
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('category.name')->sortable()->searchable(),
                TextColumn::make('uom.name')->label('UOM'),
                TextColumn::make('min_stock')->label('Min. stock')->numeric(2)->alignEnd(),
                TextColumn::make('balance.quantity')->label('Current stock')->numeric(2)->alignEnd()->default(0)
                    ->color(fn (Item $record): string => (float) ($record->balance?->quantity ?? 0) <= (float) $record->min_stock ? 'danger' : 'success'),
                TextColumn::make('balance.wac')->label('WAC')->money('INR', decimalPlaces: 2)->alignEnd()
                    ->visible(fn (): bool => Auth::user()?->isAdmin() ?? false)->toggleable(),
                TextColumn::make('balance.stock_value')->label('Stock value')->money('INR', decimalPlaces: 2)->alignEnd()
                    ->visible(fn (): bool => Auth::user()?->isAdmin() ?? false)->toggleable(),
                ApprovalActions::statusColumn(),
                TextColumn::make('rejection_reason')->label('Rejection reason')->wrap()->placeholder('—'),
                IconColumn::make('is_active')->label('Active')->boolean(),
                TextColumn::make('creator.name')->label('Created by')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('code')
            ->filters([
                SelectFilter::make('status')->options(ApprovalActions::statusOptions()),
                SelectFilter::make('category_id')->label('Category')->relationship('category', 'name'),
            ])
            ->recordActions([ActionGroup::make([EditAction::make(), ...ApprovalActions::make('Item')])]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageItems::route('/')];
    }
}
