<?php

namespace App\Filament\Resources\OpeningStocks\Pages;

use App\Filament\Resources\OpeningStocks\OpeningStockResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListOpeningStocks extends ListRecords
{
    protected static string $resource = OpeningStockResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('import')
                ->label('Import from file')
                ->icon('heroicon-o-arrow-up-tray')
                ->color('gray')
                ->url(OpeningStockResource::getUrl('import'))
                ->visible(fn (): bool => OpeningStockResource::canCreate()),
            CreateAction::make()->label('New Opening Stock'),
        ];
    }
}
