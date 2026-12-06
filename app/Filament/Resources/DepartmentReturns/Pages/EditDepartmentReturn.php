<?php

namespace App\Filament\Resources\DepartmentReturns\Pages;

use App\Filament\Concerns\SavesReturnAttachments;
use App\Filament\Resources\DepartmentReturns\DepartmentReturnResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditDepartmentReturn extends EditRecord
{
    use SavesReturnAttachments;

    protected static string $resource = DepartmentReturnResource::class;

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
