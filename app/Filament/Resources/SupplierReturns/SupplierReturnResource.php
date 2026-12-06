<?php

namespace App\Filament\Resources\SupplierReturns;

use App\Enums\SupplierReturnStatus;
use App\Enums\VoucherStatus;
use App\Filament\Resources\Shared\ReturnAttachmentsRelationManager;
use App\Filament\Resources\SupplierReturns\Pages\CreateSupplierReturn;
use App\Filament\Resources\SupplierReturns\Pages\EditSupplierReturn;
use App\Filament\Resources\SupplierReturns\Pages\ListSupplierReturns;
use App\Filament\Resources\SupplierReturns\Pages\ViewSupplierReturn;
use App\Filament\Support\ReturnAttachmentField;
use App\Models\InwardLine;
use App\Models\InwardTransaction;
use App\Models\SupplierReturn;
use BackedEnum;
use Closure;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class SupplierReturnResource extends Resource
{
    protected static ?string $model = SupplierReturn::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static string|\UnitEnum|null $navigationGroup = 'Stock Management';

    protected static ?string $modelLabel = 'Supplier Return';

    protected static ?string $pluralModelLabel = 'Supplier Returns';

    protected static ?int $navigationSort = 45;

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with(['supplier', 'creator', 'inwardTransaction'])->withCount('lines');

        // Monetary totals are loaded for Admin only.
        return Auth::user()?->isAdmin() ? $query->withSum('lines', 'return_value') : $query;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('inward_transaction_id')->label('Original Inward')
                ->options(fn () => InwardTransaction::query()->with('supplier')
                    ->where('status', VoucherStatus::Posted->value)->orderByDesc('id')->limit(300)->get()
                    ->mapWithKeys(fn (InwardTransaction $v) => [$v->id => "{$v->code} · {$v->supplier->name} · inv {$v->invoice_number} · {$v->transaction_date->format('d M Y')}"]))
                ->searchable()->required()->live()
                ->disabled(fn (string $operation): bool => $operation === 'edit')
                ->dehydrated()
                ->helperText('A return must always reference a posted Inward.')
                ->rules([fn (?SupplierReturn $record): Closure => function (string $attribute, $value, Closure $fail) use ($record) {
                    if ($record && (int) $record->getOriginal('inward_transaction_id') === (int) $value) {
                        return;
                    }
                    if (! InwardTransaction::query()->whereKey($value)->where('status', VoucherStatus::Posted->value)->exists()) {
                        $fail('Select a posted Inward voucher.');
                    }
                }]),
            Textarea::make('reason')->required()->rows(2)->maxLength(500),
            TextInput::make('credit_note_reference')->label('Debit / credit note reference')->maxLength(100)
                ->helperText('Optional; add it when the supplier gives one.'),
            Textarea::make('notes')->rows(2)->maxLength(1000),
            Textarea::make('rejection_reason')->label('Rejection reason')->disabled()->dehydrated(false)
                ->visible(fn (?SupplierReturn $record): bool => $record?->status === SupplierReturnStatus::Rejected)
                ->columnSpanFull(),
            ReturnAttachmentField::make(),
            Repeater::make('lines')
                ->relationship('lines', modifyQueryUsing: fn (Builder $query, string $operation) => ($operation === 'view' && ! Auth::user()->isAdmin())
                    ? $query->select(['id', 'supplier_return_id', 'inward_transaction_id', 'inward_line_id', 'item_id', 'uom_id', 'quantity'])
                    : $query)
                ->columnSpanFull()
                ->minItems(1)
                ->addActionLabel('Add item')
                ->schema([
                    Select::make('inward_line_id')->label('Item received')
                        ->options(function (Get $get, $livewire): array {
                            $record = self::pageRecord($livewire);
                            $voucherId = $get('../../inward_transaction_id');

                            if (! $voucherId) {
                                return [];
                            }

                            return InwardLine::query()->with('item.uom')->where('inward_transaction_id', $voucherId)->orderBy('id')->get()
                                ->mapWithKeys(fn (InwardLine $l) => [
                                    $l->id => "{$l->item->code} – {$l->item->name} (received {$l->quantity}, returnable {$l->returnableQuantity($record?->getKey())} {$l->item->uom->name})",
                                ])->all();
                        })
                        ->searchable()->required()
                        ->rules([fn (Get $get): Closure => function (string $attribute, $value, Closure $fail) use ($get) {
                            if (! InwardLine::query()->whereKey($value)->where('inward_transaction_id', $get('../../inward_transaction_id'))->exists()) {
                                $fail('This item is not on the selected Inward.');
                            }
                        }]),
                    TextInput::make('quantity')->label('Return quantity')->numeric()->minValue(0.01)->maxValue(9999999999999.99)->step(0.01)->required()
                        ->rules([fn (Get $get, $livewire): Closure => function (string $attribute, $value, Closure $fail) use ($get, $livewire) {
                            $record = self::pageRecord($livewire);
                            $line = InwardLine::query()->find($get('inward_line_id'));

                            if ($line && bccomp(number_format((float) $value, 2, '.', ''), $line->returnableQuantity($record?->getKey()), 2) > 0) {
                                $fail("Only {$line->returnableQuantity($record?->getKey())} of this receipt can still be returned.");
                            }
                        }]),
                    TextInput::make('return_value')->label('Return value')->prefix('₹')->disabled()->dehydrated(false)
                        ->visible(fn (string $operation): bool => $operation === 'view' && Auth::user()->isAdmin()),
                ])
                ->columns(3),
        ])->columns(2);
    }

    /** The Supplier Return being edited (null on the create page). */
    private static function pageRecord($livewire): ?SupplierReturn
    {
        $record = method_exists($livewire, 'getRecord') ? $livewire->getRecord() : null;

        return $record instanceof SupplierReturn ? $record : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->label('Return')->searchable()->sortable(),
                TextColumn::make('inwardTransaction.code')->label('Inward')->searchable(),
                TextColumn::make('supplier.name')->label('Supplier')->searchable(),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (SupplierReturnStatus $state): string => $state->label())
                    ->color(fn (SupplierReturnStatus $state): string => $state->color()),
                TextColumn::make('lines_count')->label('Items'),
                TextColumn::make('lines_sum_return_value')->label('Value')->money('INR')->alignEnd()
                    ->visible(fn (): bool => Auth::user()?->isAdmin() ?? false),
                TextColumn::make('dispatch_date')->date('d M Y')->placeholder('—')->toggleable(),
                TextColumn::make('credit_note_reference')->label('Credit note')->placeholder('—')->toggleable(),
                TextColumn::make('creator.name')->label('Raised by')->toggleable(),
                TextColumn::make('created_at')->label('Raised at')->dateTime('d M Y H:i')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                SelectFilter::make('status')->options(collect(SupplierReturnStatus::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all()),
                SelectFilter::make('supplier_id')->label('Supplier')->relationship('supplier', 'name')->searchable()->preload(),
            ])
            ->recordActions([
                ActionGroup::make([ViewAction::make(), EditAction::make(), DeleteAction::make()]),
            ]);
    }

    public static function getRelations(): array
    {
        return [ReturnAttachmentsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSupplierReturns::route('/'),
            'create' => CreateSupplierReturn::route('/create'),
            'view' => ViewSupplierReturn::route('/{record}'),
            'edit' => EditSupplierReturn::route('/{record}/edit'),
        ];
    }
}
