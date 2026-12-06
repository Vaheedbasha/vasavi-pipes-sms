<?php

namespace App\Filament\Resources\OutwardVouchers\Pages;

use App\Filament\Concerns\SavesOutwardAttachments;
use App\Filament\Resources\OutwardVouchers\OutwardVoucherResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditOutwardVoucher extends EditRecord
{
    use SavesOutwardAttachments;

    protected static string $resource = OutwardVoucherResource::class;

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
