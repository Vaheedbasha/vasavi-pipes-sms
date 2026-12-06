<?php

namespace App\Filament\Resources\DepartmentReturns\Pages;

use App\Filament\Resources\DepartmentReturns\DepartmentReturnResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditDepartmentReturn extends EditRecord
{
    protected static string $resource = DepartmentReturnResource::class;

    protected function getHeaderActions(): array
    {
        return [ViewAction::make(), DeleteAction::make()];
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
