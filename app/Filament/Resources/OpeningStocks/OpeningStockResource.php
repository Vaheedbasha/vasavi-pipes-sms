<?php

namespace App\Filament\Resources\OpeningStocks;

use App\Enums\VoucherStatus;
use App\Filament\Resources\OpeningStocks\Pages\CreateOpeningStock;
use App\Filament\Resources\OpeningStocks\Pages\EditOpeningStock;
use App\Filament\Resources\OpeningStocks\Pages\ImportOpeningStock;
use App\Filament\Resources\OpeningStocks\Pages\ListOpeningStocks;
use App\Filament\Resources\OpeningStocks\Pages\ViewOpeningStock;
use App\Models\Item;
use App\Models\OpeningStock;
use App\Services\OpeningStockService;
use BackedEnum;
use Closure;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class OpeningStockResource extends Resource
{
    protected static ?string $model = OpeningStock::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBoxArrowDown;

    protected static string|\UnitEnum|null $navigationGroup = 'Stock Management';

    protected static ?string $modelLabel = 'Opening Stock';

    protected static ?string $pluralModelLabel = 'Opening Stock';

    protected static ?int $navigationSort = 10;

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with('creator')->withCount('lines');

        // Monetary totals are loaded for Admin only.
        return Auth::user()?->isAdmin() ? $query->withSum('lines', 'total_value') : $query;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            DatePicker::make('transaction_date')
                ->default(now()->toDateString())
                ->maxDate(now()->toDateString())
                ->required()
                ->helperText('May be backdated. The actual entry time is recorded automatically.'),
            Textarea::make('notes')->rows(2)->maxLength(1000),
            Repeater::make('lines')
                // Viewing is read-only: for Operators the value columns are not even loaded from the database.
                ->relationship('lines', modifyQueryUsing: fn (Builder $query, string $operation) => ($operation === 'view' && ! Auth::user()->isAdmin())
                    ? $query->select(['id', 'opening_stock_id', 'item_id', 'quantity'])
                    : $query)
                ->columnSpanFull()
                ->minItems(1)
                ->addActionLabel('Add item')
                ->schema([
                    Select::make('item_id')->label('Item')
                        ->options(fn () => Item::selectable()->with('uom')->orderBy('name')->get()
                            ->mapWithKeys(fn (Item $i) => [$i->id => "{$i->code} – {$i->name} ({$i->uom->name})"]))
                        ->searchable()->required()->distinct()
                        ->rules([static::eligibleItemRule()]),
                    TextInput::make('quantity')->numeric()->minValue(0.01)->maxValue(9999999999999.99)->step(0.01)->required(),
                    // Entered once as input; never shown back to Stores Operators after posting.
                    TextInput::make('total_value')->label('Total opening value')->numeric()->minValue(0)->maxValue(9999999999999.99)->step(0.01)->prefix('₹')->required()
                        ->visible(fn (string $operation): bool => $operation !== 'view' || Auth::user()->isAdmin()),
                ])
                ->columns(3),
        ]);
    }

    private static function eligibleItemRule(): Closure
    {
        return fn (): Closure => function (string $attribute, $value, Closure $fail) {
            $item = Item::selectable()->find($value);

            if (! $item) {
                $fail('Select an approved, active item.');
            } elseif (OpeningStockService::hasActiveMovements($item)) {
                $fail('This item already has stock; Opening Stock can only be entered once.');
            }
        };
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->label('Voucher')->searchable()->sortable(),
                TextColumn::make('transaction_date')->date('d M Y')->sortable(),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (VoucherStatus $state): string => $state->label())
                    ->color(fn (VoucherStatus $state): string => $state->color()),
                TextColumn::make('lines_count')->label('Items'),
                TextColumn::make('lines_sum_total_value')->label('Total value')->money('INR')->alignEnd()
                    ->visible(fn (): bool => Auth::user()?->isAdmin() ?? false),
                TextColumn::make('creator.name')->label('Entered by'),
                TextColumn::make('created_at')->label('Entered at')->dateTime('d M Y H:i')->sortable()->toggleable(),
                TextColumn::make('posted_at')->dateTime('d M Y H:i')->placeholder('—')->toggleable(),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                SelectFilter::make('status')->options(collect(VoucherStatus::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all()),
            ])
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make(),
                    EditAction::make(),
                    DeleteAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOpeningStocks::route('/'),
            'create' => CreateOpeningStock::route('/create'),
            'import' => ImportOpeningStock::route('/import'),
            'view' => ViewOpeningStock::route('/{record}'),
            'edit' => EditOpeningStock::route('/{record}/edit'),
        ];
    }
}
