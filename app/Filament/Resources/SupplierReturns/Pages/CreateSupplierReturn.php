<?php

namespace App\Filament\Resources\SupplierReturns\Pages;

use App\Filament\Concerns\SavesReturnAttachments;
use App\Filament\Resources\SupplierReturns\SupplierReturnResource;
use Filament\Resources\Pages\CreateRecord;

class CreateSupplierReturn extends CreateRecord
{
    use SavesReturnAttachments;

    protected static string $resource = SupplierReturnResource::class;

    // Saving creates a Draft only. Stock changes only when the approved return is posted after dispatch.
    protected function getCreateFormActionLabel(): string
    {
        return 'Save draft';
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return $this->stashAttachments($data);
    }

    protected function afterCreate(): void
    {
        $this->persistAttachments($this->getRecord());
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
