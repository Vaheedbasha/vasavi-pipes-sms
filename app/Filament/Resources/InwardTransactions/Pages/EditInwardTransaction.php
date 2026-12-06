<?php

namespace App\Filament\Resources\InwardTransactions\Pages;

use App\Filament\Resources\InwardTransactions\InwardTransactionResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditInwardTransaction extends EditRecord
{
    protected static string $resource = InwardTransactionResource::class;

    protected function getHeaderActions(): array
    {
        return [ViewAction::make(), DeleteAction::make()];
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
