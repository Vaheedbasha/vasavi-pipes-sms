<?php

namespace App\Filament\Resources\InwardTransactions;

use App\Enums\VoucherStatus;
use App\Filament\Resources\InwardTransactions\Pages\CreateInwardTransaction;
use App\Filament\Resources\InwardTransactions\Pages\EditInwardTransaction;
use App\Filament\Resources\InwardTransactions\Pages\ListInwardTransactions;
use App\Filament\Resources\InwardTransactions\Pages\ViewInwardTransaction;
use App\Models\InwardTransaction;
use App\Models\Item;
use App\Models\Supplier;
use BackedEnum;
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
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Unique;

class InwardTransactionResource extends Resource
{
    protected static ?string $model = InwardTransaction::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowDownTray;

    protected static string|\UnitEnum|null $navigationGroup = 'Stock Management';

    protected static ?string $modelLabel = 'Inward';

    protected static ?string $pluralModelLabel = 'Inward';

    protected static ?int $navigationSort = 20;

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with(['supplier', 'creator'])->withCount('lines');

        // Monetary totals are loaded for Admin only.
        return Auth::user()?->isAdmin() ? $query->withSum('lines', 'line_total') : $query;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('supplier_id')->label('Supplier')
                ->options(fn () => Supplier::selectable()->orderBy('name')->get()->mapWithKeys(fn ($s) => [$s->id => "{$s->code} – {$s->name}"]))
                ->searchable()->required()
                ->rules([fn (?InwardTransaction $record): \Closure => function (string $attribute, $value, \Closure $fail) use ($record) {
                    if ($record && (int) $record->getOriginal('supplier_id') === (int) $value) {
                        return;
                    }
                    if (! Supplier::selectable()->whereKey($value)->exists()) {
                        $fail('Select an approved, active supplier.');
                    }
                }]),
            TextInput::make('invoice_number')->required()->maxLength(60)
                ->unique(
                    ignoreRecord: true,
                    modifyRuleUsing: fn (Unique $rule, Get $get) => $rule
                        ->where('supplier_id', $get('supplier_id'))
                        ->whereIn('status', ['draft', 'posted']),
                )
                ->validationMessages(['unique' => 'This supplier invoice has already been entered.']),
            DatePicker::make('invoice_date')->required()->maxDate(now()->toDateString()),
            DatePicker::make('transaction_date')->label('Received on')->default(now()->toDateString())->required()->maxDate(now()->toDateString())
                ->helperText('May be backdated. The actual entry time is recorded automatically.'),
            TextInput::make('invoice_total')->label('Invoice total (only if the invoice shows one combined total)')
                ->numeric()->minValue(0)->maxValue(9999999999999.99)->step(0.01)->prefix('₹')->live(onBlur: true)
                ->visible(fn (string $operation): bool => $operation !== 'view' || Auth::user()->isAdmin())
                ->helperText('Leave blank if each item has its own amount. If you enter it, split it across the item lines yourself; the lines must add up to it exactly.'),
            Textarea::make('notes')->rows(2)->maxLength(1000)->columnSpanFull(),
            Repeater::make('lines')
                ->relationship('lines', modifyQueryUsing: fn (Builder $query, string $operation) => ($operation === 'view' && ! Auth::user()->isAdmin())
                    ? $query->select(['id', 'inward_transaction_id', 'item_id', 'uom_id', 'quantity'])
                    : $query)
                ->columnSpanFull()
                ->minItems(1)
                ->addActionLabel('Add item')
                ->live()
                ->schema([
                    Select::make('item_id')->label('Item')
                        ->options(fn () => Item::selectable()->orderBy('name')->get()->mapWithKeys(fn (Item $i) => [$i->id => "{$i->code} – {$i->name}"]))
                        ->searchable()->required()->live()
                        ->rules([fn (): \Closure => function (string $attribute, $value, \Closure $fail) {
                            if (! Item::selectable()->whereKey($value)->exists()) {
                                $fail('Select an approved, active item.');
                            }
                        }]),
                    Text::make(fn (Get $get): string => 'UOM: '.($get('item_id') ? (Item::with('uom')->find($get('item_id'))?->uom?->name ?? '—') : '—')),
                    TextInput::make('quantity')->numeric()->minValue(0.01)->maxValue(9999999999999.99)->step(0.01)->required(),
                    // Entered as input; never shown back to Stores Operators after saving.
                    TextInput::make('line_total')->label('Item total')->numeric()->minValue(0)->maxValue(9999999999999.99)->step(0.01)->prefix('₹')->required()->live(onBlur: true)
                        ->visible(fn (string $operation): bool => $operation !== 'view' || Auth::user()->isAdmin()),
                ])
                ->columns(4),
            Text::make(function (Get $get): string {
                $lines = collect($get('lines') ?? []);
                $sum = $lines->reduce(fn (string $carry, $l) => bcadd($carry, is_numeric($l['line_total'] ?? null) ? number_format((float) $l['line_total'], 2, '.', '') : '0', 2), '0');
                $text = 'Lines total: ₹'.number_format((float) $sum, 2);
                $invoice = $get('invoice_total');

                if (is_numeric($invoice)) {
                    $diff = bcsub(number_format((float) $invoice, 2, '.', ''), $sum, 2);
                    $text .= bccomp($diff, '0', 2) === 0
                        ? ' · matches the invoice total'
                        : ' · difference to invoice total: ₹'.number_format((float) $diff, 2).' (must be 0 to post)';
                }

                return $text;
            })->columnSpanFull()
                ->visible(fn (string $operation): bool => $operation !== 'view'),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->label('Voucher')->searchable()->sortable(),
                TextColumn::make('transaction_date')->label('Received')->date('d M Y')->sortable(),
                TextColumn::make('supplier.name')->label('Supplier')->searchable(),
                TextColumn::make('invoice_number')->label('Invoice no.')->searchable(),
                TextColumn::make('invoice_date')->date('d M Y')->sortable()->toggleable(),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (VoucherStatus $state): string => $state->label())
                    ->color(fn (VoucherStatus $state): string => $state->color()),
                TextColumn::make('lines_count')->label('Items'),
                TextColumn::make('lines_sum_line_total')->label('Total')->money('INR')->alignEnd()
                    ->visible(fn (): bool => Auth::user()?->isAdmin() ?? false),
                TextColumn::make('creator.name')->label('Entered by')->toggleable(),
                TextColumn::make('created_at')->label('Entered at')->dateTime('d M Y H:i')->sortable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('posted_at')->dateTime('d M Y H:i')->placeholder('—')->toggleable(),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                SelectFilter::make('status')->options(collect(VoucherStatus::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all()),
                SelectFilter::make('supplier_id')->label('Supplier')->relationship('supplier', 'name')->searchable()->preload(),
                Filter::make('date_range')
                    ->schema([DatePicker::make('from'), DatePicker::make('until')])
                    ->query(fn (Builder $q, array $data) => $q
                        ->when($data['from'] ?? null, fn ($q, $d) => $q->whereDate('transaction_date', '>=', $d))
                        ->when($data['until'] ?? null, fn ($q, $d) => $q->whereDate('transaction_date', '<=', $d))),
            ])
            ->recordActions([
                ActionGroup::make([ViewAction::make(), EditAction::make(), DeleteAction::make()]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListInwardTransactions::route('/'),
            'create' => CreateInwardTransaction::route('/create'),
            'view' => ViewInwardTransaction::route('/{record}'),
            'edit' => EditInwardTransaction::route('/{record}/edit'),
        ];
    }
}
