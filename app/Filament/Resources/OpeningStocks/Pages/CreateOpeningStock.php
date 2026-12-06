<?php

namespace App\Filament\Resources\OpeningStocks\Pages;

use App\Filament\Resources\OpeningStocks\OpeningStockResource;
use Filament\Resources\Pages\CreateRecord;

class CreateOpeningStock extends CreateRecord
{
    protected static string $resource = OpeningStockResource::class;

    // Saving creates a Draft only. Stock changes only when the voucher is posted.
    protected function getCreateFormActionLabel(): string
    {
        return 'Save draft';
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
