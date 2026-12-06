<?php

namespace App\Filament\Resources\StockVerifications\Pages;

use App\Filament\Resources\StockVerifications\StockVerificationResource;
use Filament\Resources\Pages\CreateRecord;

class CreateStockVerification extends CreateRecord
{
    protected static string $resource = StockVerificationResource::class;

    // Saving creates a Draft only. Stock never changes until an Admin approves the verification.
    protected function getCreateFormActionLabel(): string
    {
        return 'Save draft';
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
