<?php

namespace App\Filament\Resources\InwardTransactions\Pages;

use App\Filament\Resources\InwardTransactions\InwardTransactionResource;
use Filament\Resources\Pages\CreateRecord;

class CreateInwardTransaction extends CreateRecord
{
    protected static string $resource = InwardTransactionResource::class;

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
