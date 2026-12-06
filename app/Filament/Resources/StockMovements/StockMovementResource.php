<?php

namespace App\Filament\Resources\StockMovements;

use App\Enums\MovementType;
use App\Filament\Resources\StockMovements\Pages\ListStockMovements;
use App\Models\Item;
use App\Models\StockMovement;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/** Read-only Stock Ledger. Monetary columns exist for Admin only (never selected for Operators). */
class StockMovementResource extends Resource
{
    protected static ?string $model = StockMovement::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;

    protected static string|\UnitEnum|null $navigationGroup = 'Stock Management';

    protected static ?string $modelLabel = 'stock movement';

    protected static ?string $pluralModelLabel = 'Stock Ledger';

    protected static ?int $navigationSort = 90;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with(['item:id,code,name', 'user:id,name', 'source']);

        if (Auth::user()?->isAdmin()) {
            return $query;
        }

        // Operators: explicit column list, so cost/value data never leaves the database.
        return $query->select([
            'id', 'item_id', 'movement_type', 'source_type', 'source_id', 'transaction_date',
            'entered_at', 'quantity_in', 'quantity_out', 'balance_after', 'created_by', 'reason',
        ]);
    }

    public static function table(Table $table): Table
    {
        $admin = fn (): bool => Auth::user()?->isAdmin() ?? false;

        return $table
            ->columns([
                TextColumn::make('transaction_date')->date('d M Y')->sortable(),
                TextColumn::make('entered_at')->label('Entered at')->dateTime('d M Y H:i')->sortable()->toggleable(),
                TextColumn::make('item.code')->label('Item code')->searchable(),
                TextColumn::make('item.name')->label('Item')->searchable(),
                TextColumn::make('movement_type')->label('Type')->badge()
                    ->formatStateUsing(fn (MovementType $state): string => $state->label()),
                TextColumn::make('source.code')->label('Reference'),
                TextColumn::make('quantity_in')->label('In')->numeric(2)->alignEnd(),
                TextColumn::make('quantity_out')->label('Out')->numeric(2)->alignEnd(),
                TextColumn::make('balance_after')->label('Balance')->numeric(2)->alignEnd(),
                TextColumn::make('unit_cost')->label('Unit cost')->money('INR', decimalPlaces: 2)->alignEnd()->visible($admin),
                TextColumn::make('value_change')->label('Value change')->money('INR', decimalPlaces: 2)->alignEnd()->visible($admin),
                TextColumn::make('value_after')->label('Stock value')->money('INR', decimalPlaces: 2)->alignEnd()->visible($admin),
                TextColumn::make('user.name')->label('By')->toggleable(),
                TextColumn::make('reason')->wrap()->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                SelectFilter::make('item_id')->label('Item')
                    ->options(fn () => Item::orderBy('name')->get()->mapWithKeys(fn ($i) => [$i->id => "{$i->code} – {$i->name}"]))
                    ->searchable(),
                SelectFilter::make('movement_type')->label('Type')
                    ->options(collect(MovementType::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all()),
                Filter::make('date_range')
                    ->schema([DatePicker::make('from'), DatePicker::make('until')])
                    ->query(fn (Builder $q, array $data) => $q
                        ->when($data['from'] ?? null, fn ($q, $d) => $q->whereDate('transaction_date', '>=', $d))
                        ->when($data['until'] ?? null, fn ($q, $d) => $q->whereDate('transaction_date', '<=', $d))),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListStockMovements::route('/')];
    }
}
