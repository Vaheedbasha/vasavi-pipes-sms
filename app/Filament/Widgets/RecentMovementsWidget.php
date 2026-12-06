<?php

namespace App\Filament\Widgets;

use App\Enums\MovementType;
use App\Filament\Resources\StockMovements\StockMovementResource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

/** Latest ledger rows. Reuses the ledger resource query, which never selects cost columns for Operators. */
class RecentMovementsWidget extends TableWidget
{
    protected static ?int $sort = 4;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = ['default' => 'full', 'xl' => 1];

    public function table(Table $table): Table
    {
        return $table
            ->heading('Recent stock movements')
            ->query(fn (): Builder => StockMovementResource::getEloquentQuery())
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('transaction_date')->label('Date')->date('d M'),
                TextColumn::make('item.name')->label('Item')->limit(28)->description(fn ($r): string => (string) ($r->source?->code ?? '')),
                TextColumn::make('movement_type')->label('Type')->badge()
                    ->formatStateUsing(fn (MovementType $state): string => $state->label()),
                TextColumn::make('quantity_in')->label('In')->numeric(2)->alignEnd()->placeholder('—')
                    ->formatStateUsing(fn ($state): ?string => (float) $state > 0 ? number_format((float) $state, 2) : null),
                TextColumn::make('quantity_out')->label('Out')->numeric(2)->alignEnd()->placeholder('—')
                    ->formatStateUsing(fn ($state): ?string => (float) $state > 0 ? number_format((float) $state, 2) : null),
            ])
            ->paginated([5, 10])
            ->defaultPaginationPageOption(5);
    }
}
