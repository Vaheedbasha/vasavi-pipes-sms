<?php

namespace App\Filament\Resources\OutwardVouchers\Pages;

use App\Filament\Concerns\SavesOutwardAttachments;
use App\Filament\Resources\OutwardVouchers\OutwardVoucherResource;
use Filament\Resources\Pages\CreateRecord;

class CreateOutwardVoucher extends CreateRecord
{
    use SavesOutwardAttachments;

    protected static string $resource = OutwardVoucherResource::class;

    // Saving creates a Draft only. Stock changes only when the voucher is posted.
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
