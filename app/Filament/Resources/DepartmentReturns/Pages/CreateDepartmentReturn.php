<?php

namespace App\Filament\Resources\DepartmentReturns\Pages;

use App\Filament\Resources\DepartmentReturns\DepartmentReturnResource;
use Filament\Resources\Pages\CreateRecord;

class CreateDepartmentReturn extends CreateRecord
{
    protected static string $resource = DepartmentReturnResource::class;

    // Saving creates a Draft only. Stock changes only when the return is posted.
    protected function getCreateFormActionLabel(): string
    {
        return 'Save draft';
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
