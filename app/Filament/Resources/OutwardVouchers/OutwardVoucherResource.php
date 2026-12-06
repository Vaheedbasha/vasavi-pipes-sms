<?php

namespace App\Filament\Resources\OutwardVouchers;

use App\Enums\VoucherStatus;
use App\Filament\Resources\OutwardVouchers\Pages\CreateOutwardVoucher;
use App\Filament\Resources\OutwardVouchers\Pages\EditOutwardVoucher;
use App\Filament\Resources\OutwardVouchers\Pages\ListOutwardVouchers;
use App\Filament\Resources\OutwardVouchers\Pages\ViewOutwardVoucher;
use App\Filament\Resources\OutwardVouchers\RelationManagers\AttachmentsRelationManager;
use App\Models\Department;
use App\Models\Item;
use App\Models\ItemBalance;
use App\Models\Machine;
use App\Models\OutwardAttachment;
use App\Models\OutwardVoucher;
use BackedEnum;
use Closure;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class OutwardVoucherResource extends Resource
{
    protected static ?string $model = OutwardVoucher::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUpTray;

    protected static string|\UnitEnum|null $navigationGroup = 'Stock Management';

    protected static ?string $modelLabel = 'Outward';

    protected static ?string $pluralModelLabel = 'Outward';

    protected static ?int $navigationSort = 30;

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with(['department', 'creator'])->withCount('lines');

        // Monetary totals are loaded for Admin only.
        return Auth::user()?->isAdmin() ? $query->withSum('lines', 'issue_value') : $query;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('department_id')->label('Department')
                ->options(fn () => Department::selectable()->orderBy('name')->get()->mapWithKeys(fn ($d) => [$d->id => "{$d->code} – {$d->name}"]))
                ->searchable()->required()->live()
                ->afterStateUpdated(function (Get $get, Set $set) {
                    // A machine belongs to the department it was picked for: clear them on change.
                    $set('lines', collect($get('lines') ?? [])->map(fn ($line) => [...$line, 'machine_id' => null])->all());
                })
                ->rules([fn (?OutwardVoucher $record): Closure => function (string $attribute, $value, Closure $fail) use ($record) {
                    if ($record && (int) $record->getOriginal('department_id') === (int) $value) {
                        return;
                    }
                    if (! Department::selectable()->whereKey($value)->exists()) {
                        $fail('Select an active department.');
                    }
                }]),
            DatePicker::make('transaction_date')->label('Issue date')->default(now()->toDateString())->required()->maxDate(now()->toDateString())
                ->helperText('May be backdated. The actual entry time is recorded automatically.'),
            TextInput::make('requested_by')->label('Requested by')->required()->maxLength(100)
                ->helperText('Type the name of the person who asked for the material.'),
            Textarea::make('notes')->rows(2)->maxLength(1000),
            FileUpload::make('new_attachments')->label('Voucher attachment (mandatory to post)')
                ->multiple()->maxFiles(OutwardAttachment::MAX_FILES)->maxSize(OutwardAttachment::MAX_KB)
                ->acceptedFileTypes(OutwardAttachment::MIMES)
                ->disk(OutwardAttachment::DISK)->directory('outward-attachments')->visibility('private')
                ->storeFileNamesIn('attachment_names')
                ->previewable(false)->downloadable(false)->openable(false)
                ->visible(fn (string $operation): bool => $operation !== 'view')
                ->helperText('PDF, JPG or PNG, up to 5 MB each, up to 5 files. Needed before the voucher can be posted.')
                ->columnSpanFull(),
            Repeater::make('lines')
                ->relationship('lines', modifyQueryUsing: fn (Builder $query, string $operation) => ($operation === 'view' && ! Auth::user()->isAdmin())
                    ? $query->select(['id', 'outward_voucher_id', 'item_id', 'uom_id', 'machine_id', 'quantity'])
                    : $query)
                ->columnSpanFull()
                ->minItems(1)
                ->addActionLabel('Add item')
                ->live()
                ->schema([
                    Select::make('item_id')->label('Item')
                        ->options(fn () => Item::selectable()->orderBy('name')->get()->mapWithKeys(fn (Item $i) => [$i->id => "{$i->code} – {$i->name}"]))
                        ->searchable()->required()->live()
                        ->rules([fn (): Closure => function (string $attribute, $value, Closure $fail) {
                            if (! Item::selectable()->whereKey($value)->exists()) {
                                $fail('Select an approved, active item.');
                            }
                        }]),
                    TextInput::make('quantity')->numeric()->minValue(0.01)->maxValue(9999999999999.99)->step(0.01)->required(),
                    Select::make('machine_id')->label('Machine (optional)')
                        ->options(fn (Get $get) => $get('../../department_id')
                            ? Machine::forDepartment((int) $get('../../department_id'))->orderBy('name')->get()->mapWithKeys(fn ($m) => [$m->id => "{$m->code} – {$m->name}"])
                            : [])
                        ->searchable()->nullable()
                        ->rules([fn (Get $get): Closure => function (string $attribute, $value, Closure $fail) use ($get) {
                            if ($value && ! Machine::forDepartment((int) $get('../../department_id'))->whereKey($value)->exists()) {
                                $fail('This machine is not associated with the selected department.');
                            }
                        }]),
                    Text::make(function (Get $get): string {
                        $itemId = $get('item_id');
                        if (! $itemId) {
                            return 'Select an item to see its UOM and available stock.';
                        }
                        $item = Item::with('uom')->find($itemId);
                        $available = ItemBalance::query()->whereKey($itemId)->value('quantity') ?? '0.00';

                        return 'UOM: '.($item?->uom?->name ?? '—').' · Available: '.number_format((float) $available, 2);
                    }),
                    TextInput::make('issue_value')->label('Issue value')->prefix('₹')->disabled()->dehydrated(false)
                        ->visible(fn (string $operation): bool => $operation === 'view' && Auth::user()->isAdmin()),
                ])
                ->columns(3),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->label('Voucher')->searchable()->sortable(),
                TextColumn::make('transaction_date')->label('Issued')->date('d M Y')->sortable(),
                TextColumn::make('department.name')->label('Department')->searchable(),
                TextColumn::make('requested_by')->label('Requested by')->searchable(),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (VoucherStatus $state): string => $state->label())
                    ->color(fn (VoucherStatus $state): string => $state->color()),
                TextColumn::make('lines_count')->label('Items'),
                TextColumn::make('lines_sum_issue_value')->label('Issue value')->money('INR')->alignEnd()
                    ->visible(fn (): bool => Auth::user()?->isAdmin() ?? false),
                TextColumn::make('creator.name')->label('Issued by')->toggleable(),
                TextColumn::make('created_at')->label('Entered at')->dateTime('d M Y H:i')->sortable()->toggleable(isToggledHiddenByDefault: true),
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
        return [AttachmentsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOutwardVouchers::route('/'),
            'create' => CreateOutwardVoucher::route('/create'),
            'view' => ViewOutwardVoucher::route('/{record}'),
            'edit' => EditOutwardVoucher::route('/{record}/edit'),
        ];
    }
}
