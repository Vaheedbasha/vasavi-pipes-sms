<?php

namespace App\Filament\Resources\DepartmentReturns;

use App\Enums\VoucherStatus;
use App\Filament\Resources\DepartmentReturns\Pages\CreateDepartmentReturn;
use App\Filament\Resources\DepartmentReturns\Pages\EditDepartmentReturn;
use App\Filament\Resources\DepartmentReturns\Pages\ListDepartmentReturns;
use App\Filament\Resources\DepartmentReturns\Pages\ViewDepartmentReturn;
use App\Filament\Resources\Shared\ReturnAttachmentsRelationManager;
use App\Filament\Support\ReturnAttachmentField;
use App\Models\DepartmentReturn;
use App\Models\OutwardLine;
use App\Models\OutwardVoucher;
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
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class DepartmentReturnResource extends Resource
{
    protected static ?string $model = DepartmentReturn::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUturnLeft;

    protected static string|\UnitEnum|null $navigationGroup = 'Stock Management';

    protected static ?string $modelLabel = 'Department Return';

    protected static ?string $pluralModelLabel = 'Department Returns';

    protected static ?int $navigationSort = 40;

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with(['department', 'creator', 'outwardVoucher'])->withCount('lines');

        // Monetary totals are loaded for Admin only.
        return Auth::user()?->isAdmin() ? $query->withSum('lines', 'return_value') : $query;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('outward_voucher_id')->label('Original Outward voucher')
                ->options(fn () => OutwardVoucher::query()->with('department')
                    ->where('status', VoucherStatus::Posted->value)->orderByDesc('id')->limit(300)->get()
                    ->mapWithKeys(fn (OutwardVoucher $v) => [$v->id => "{$v->code} · {$v->department->name} · {$v->transaction_date->format('d M Y')}"]))
                ->searchable()->required()->live()
                ->disabled(fn (string $operation): bool => $operation === 'edit')
                ->dehydrated()
                ->rules([fn (?DepartmentReturn $record): Closure => function (string $attribute, $value, Closure $fail) use ($record) {
                    if ($record && (int) $record->getOriginal('outward_voucher_id') === (int) $value) {
                        return;
                    }
                    if (! OutwardVoucher::query()->whereKey($value)->where('status', VoucherStatus::Posted->value)->exists()) {
                        $fail('Select a posted Outward voucher.');
                    }
                }]),
            DatePicker::make('transaction_date')->label('Return date')->default(now()->toDateString())->required()->maxDate(now()->toDateString())
                ->helperText('May be backdated, but not earlier than the Outward date.'),
            Textarea::make('reason')->required()->rows(2)->maxLength(500),
            Textarea::make('inspection_remarks')->label('Inspection remarks')->required()->rows(2)->maxLength(1000),
            ReturnAttachmentField::make(),
            Repeater::make('lines')
                ->relationship('lines', modifyQueryUsing: fn (Builder $query, string $operation) => ($operation === 'view' && ! Auth::user()->isAdmin())
                    ? $query->select(['id', 'department_return_id', 'outward_voucher_id', 'outward_line_id', 'item_id', 'uom_id', 'received_quantity', 'accepted_quantity', 'rejected_quantity'])
                    : $query)
                ->columnSpanFull()
                ->minItems(1)
                ->addActionLabel('Add item')
                ->schema([
                    Select::make('outward_line_id')->label('Item issued')
                        ->options(function (Get $get): array {
                            $voucherId = $get('../../outward_voucher_id');

                            if (! $voucherId) {
                                return [];
                            }

                            return OutwardLine::query()->with('item.uom')->where('outward_voucher_id', $voucherId)->orderBy('id')->get()
                                ->mapWithKeys(fn (OutwardLine $l) => [
                                    $l->id => "{$l->item->code} – {$l->item->name} (issued {$l->quantity}, returnable {$l->returnableQuantity()} {$l->item->uom->name})",
                                ])->all();
                        })
                        ->searchable()->required()
                        ->rules([fn (Get $get): Closure => function (string $attribute, $value, Closure $fail) use ($get) {
                            if (! OutwardLine::query()->whereKey($value)->where('outward_voucher_id', $get('../../outward_voucher_id'))->exists()) {
                                $fail('This item is not on the selected Outward voucher.');
                            }
                        }]),
                    TextInput::make('received_quantity')->label('Received')->numeric()->minValue(0.01)->maxValue(9999999999999.99)->step(0.01)->required()->live(onBlur: true),
                    TextInput::make('accepted_quantity')->label('Accepted (back to stock)')->numeric()->minValue(0)->maxValue(9999999999999.99)->step(0.01)->required()->live(onBlur: true),
                    TextInput::make('rejected_quantity')->label('Rejected (not restocked)')->numeric()->minValue(0)->maxValue(9999999999999.99)->step(0.01)->required()
                        ->rules([fn (Get $get): Closure => function (string $attribute, $value, Closure $fail) use ($get) {
                            $sum = bcadd(number_format((float) $get('accepted_quantity'), 2, '.', ''), number_format((float) $value, 2, '.', ''), 2);
                            if (bccomp($sum, number_format((float) $get('received_quantity'), 2, '.', ''), 2) !== 0) {
                                $fail('Accepted + rejected must equal the received quantity.');
                            }
                        }]),
                    TextInput::make('return_value')->label('Return value')->prefix('₹')->disabled()->dehydrated(false)
                        ->visible(fn (string $operation): bool => $operation === 'view' && Auth::user()->isAdmin()),
                ])
                ->columns(3),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->label('Return')->searchable()->sortable(),
                TextColumn::make('transaction_date')->label('Returned')->date('d M Y')->sortable(),
                TextColumn::make('outwardVoucher.code')->label('Outward')->searchable(),
                TextColumn::make('department.name')->label('Department')->searchable(),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (VoucherStatus $state): string => $state->label())
                    ->color(fn (VoucherStatus $state): string => $state->color()),
                TextColumn::make('lines_count')->label('Items'),
                TextColumn::make('lines_sum_return_value')->label('Restocked value')->money('INR')->alignEnd()
                    ->visible(fn (): bool => Auth::user()?->isAdmin() ?? false),
                TextColumn::make('creator.name')->label('Entered by')->toggleable(),
                TextColumn::make('posted_at')->dateTime('d M Y H:i')->placeholder('—')->toggleable(),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                SelectFilter::make('status')->options(collect(VoucherStatus::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all()),
                SelectFilter::make('department_id')->label('Department')->relationship('department', 'name')->searchable()->preload(),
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

    public static function getRelations(): array
    {
        return [ReturnAttachmentsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDepartmentReturns::route('/'),
            'create' => CreateDepartmentReturn::route('/create'),
            'view' => ViewDepartmentReturn::route('/{record}'),
            'edit' => EditDepartmentReturn::route('/{record}/edit'),
        ];
    }
}
