<?php

namespace App\Filament\Widgets;

use App\Models\Item;
use App\Services\DashboardData;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

/** Reorder list. Quantities only, so it is safe for every role. */
class LowStockWidget extends TableWidget
{
    protected static ?int $sort = 3;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = ['default' => 'full', 'xl' => 1];

    public function table(Table $table): Table
    {
        return $table
            ->heading('Low stock / reorder')
            ->query(fn (): Builder => DashboardData::lowStockQuery()
                ->with(['category:id,name', 'uom:id,name'])
                ->select('items.*')
                ->selectRaw('COALESCE((SELECT quantity FROM item_balances WHERE item_balances.item_id = items.id), 0) AS current_stock')
                ->orderByRaw('items.min_stock - COALESCE((SELECT quantity FROM item_balances WHERE item_balances.item_id = items.id), 0) DESC'))
            ->columns([
                TextColumn::make('name')->label('Item')->description(fn (Item $r): string => $r->code),
                TextColumn::make('category.name')->label('Category')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('current_stock')->label('In stock')->numeric(2)->alignEnd()
                    ->badge()->color(fn ($state): string => (float) $state <= 0 ? 'danger' : 'warning')
                    ->suffix(fn (Item $r): string => ' '.($r->uom?->name ?? '')),
                TextColumn::make('min_stock')->label('Minimum')->numeric(2)->alignEnd(),
            ])
            ->paginated([5, 10])
            ->defaultPaginationPageOption(5)
            ->emptyStateHeading('No items below minimum stock')
            ->emptyStateIcon('heroicon-o-check-circle');
    }
}
