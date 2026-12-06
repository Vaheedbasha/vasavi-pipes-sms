<?php

namespace App\Filament\Resources\StockVerifications;

use App\Enums\VerificationStatus;
use App\Filament\Resources\StockVerifications\Pages\CreateStockVerification;
use App\Filament\Resources\StockVerifications\Pages\EditStockVerification;
use App\Filament\Resources\StockVerifications\Pages\ListStockVerifications;
use App\Filament\Resources\StockVerifications\Pages\ViewStockVerification;
use App\Models\Item;
use App\Models\ItemBalance;
use App\Models\StockVerification;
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
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class StockVerificationResource extends Resource
{
    protected static ?string $model = StockVerification::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static string|\UnitEnum|null $navigationGroup = 'Stock Management';

    protected static ?string $modelLabel = 'Stock Verification';

    protected static ?string $pluralModelLabel = 'Stock Verification';

    protected static ?int $navigationSort = 50;

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with(['creator', 'decider'])->withCount([
            'lines',
            'lines as variance_lines_count' => fn (Builder $q) => $q->where('variance', '!=', 0),
        ]);

        // Monetary totals are loaded for Admin only.
        return Auth::user()?->isAdmin() ? $query->withSum('lines', 'adjustment_value') : $query;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            DatePicker::make('count_date')->label('Count date')->default(now()->toDateString())->required()->maxDate(now()->toDateString()),
            Textarea::make('notes')->rows(2)->maxLength(1000),
            Textarea::make('rejection_reason')->label('Rejection reason')->disabled()->dehydrated(false)
                ->visible(fn (?StockVerification $record): bool => $record?->status === VerificationStatus::Rejected)
                ->columnSpanFull(),
            Repeater::make('lines')
                ->relationship('lines', modifyQueryUsing: fn (Builder $query, string $operation) => ($operation === 'view' && ! Auth::user()->isAdmin())
                    ? $query->select(['id', 'stock_verification_id', 'item_id', 'uom_id', 'counted_quantity', 'reason', 'system_quantity', 'variance'])
                    : $query)
                ->columnSpanFull()
                ->minItems(1)
                ->addActionLabel('Add counted item')
                ->live()
                ->schema([
                    Select::make('item_id')->label('Item')
                        ->options(fn () => Item::selectable()->orderBy('name')->get()->mapWithKeys(fn (Item $i) => [$i->id => "{$i->code} – {$i->name}"]))
                        ->searchable()->required()->live()
                        ->distinct()
                        ->rules([fn (): Closure => function (string $attribute, $value, Closure $fail) {
                            if (! Item::selectable()->whereKey($value)->exists()) {
                                $fail('Select an approved, active item.');
                            }
                        }]),
                    TextInput::make('counted_quantity')->label('Counted (physical)')->numeric()->minValue(0)->maxValue(9999999999999.99)->step(0.01)->required()->live(onBlur: true),
                    Textarea::make('reason')->label('Reason for difference')->rows(1)->maxLength(500)
                        ->helperText('Required whenever the count differs from the system.'),
                    Text::make(function (Get $get): string {
                        $itemId = $get('item_id');
                        if (! $itemId) {
                            return 'Select an item to see its system quantity.';
                        }
                        $item = Item::with('uom')->find($itemId);
                        $system = (string) (ItemBalance::query()->whereKey($itemId)->value('quantity') ?? '0.00');
                        $text = 'System now: '.number_format((float) $system, 2).' '.($item?->uom?->name ?? '');

                        if (is_numeric($get('counted_quantity'))) {
                            $variance = bcsub(number_format((float) $get('counted_quantity'), 2, '.', ''), $system, 2);
                            $text .= ' · Variance: '.($variance > 0 ? '+' : '').number_format((float) $variance, 2);
                        }

                        return $text;
                    }),
                    TextInput::make('system_quantity')->label('System quantity at submission')->disabled()->dehydrated(false)
                        ->visible(fn (string $operation): bool => $operation === 'view'),
                    TextInput::make('variance')->label('Variance')->disabled()->dehydrated(false)
                        ->visible(fn (string $operation): bool => $operation === 'view'),
                    TextInput::make('adjustment_value')->label('Adjustment value')->prefix('₹')->disabled()->dehydrated(false)
                        ->visible(fn (string $operation): bool => $operation === 'view' && Auth::user()->isAdmin()),
                ])
                ->columns(3),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->label('Verification')->searchable()->sortable(),
                TextColumn::make('count_date')->label('Counted on')->date('d M Y')->sortable(),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (VerificationStatus $state): string => $state->label())
                    ->color(fn (VerificationStatus $state): string => $state->color()),
                TextColumn::make('lines_count')->label('Items'),
                TextColumn::make('variance_lines_count')->label('With variance'),
                TextColumn::make('lines_sum_adjustment_value')->label('Net adjustment')->money('INR')->alignEnd()
                    ->visible(fn (): bool => Auth::user()?->isAdmin() ?? false),
                TextColumn::make('creator.name')->label('Counted by')->toggleable(),
                TextColumn::make('decider.name')->label('Decided by')->placeholder('—')->toggleable(),
                TextColumn::make('decided_at')->dateTime('d M Y H:i')->placeholder('—')->toggleable(),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                SelectFilter::make('status')->options(collect(VerificationStatus::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all()),
            ])
            ->recordActions([
                ActionGroup::make([ViewAction::make(), EditAction::make(), DeleteAction::make()]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStockVerifications::route('/'),
            'create' => CreateStockVerification::route('/create'),
            'view' => ViewStockVerification::route('/{record}'),
            'edit' => EditStockVerification::route('/{record}/edit'),
        ];
    }
}
