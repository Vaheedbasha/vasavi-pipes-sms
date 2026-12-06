<?php

namespace App\Filament\Resources\SupplierReturns\Pages;

use App\Filament\Concerns\SavesReturnAttachments;
use App\Filament\Resources\SupplierReturns\SupplierReturnResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditSupplierReturn extends EditRecord
{
    use SavesReturnAttachments;

    protected static string $resource = SupplierReturnResource::class;

    protected function getHeaderActions(): array
    {
        return [ViewAction::make(), DeleteAction::make()];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return $this->stashAttachments($data);
    }

    protected function afterSave(): void
    {
        $this->persistAttachments($this->getRecord());
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
