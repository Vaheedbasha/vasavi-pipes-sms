<?php

namespace App\Filament\Resources\StockVerifications\Pages;

use App\Filament\Resources\StockVerifications\StockVerificationResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListStockVerifications extends ListRecords
{
    protected static string $resource = StockVerificationResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New Verification')];
    }
}
