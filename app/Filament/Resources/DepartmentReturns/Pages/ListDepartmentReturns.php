<?php

namespace App\Filament\Resources\DepartmentReturns\Pages;

use App\Filament\Resources\DepartmentReturns\DepartmentReturnResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListDepartmentReturns extends ListRecords
{
    protected static string $resource = DepartmentReturnResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New Return')];
    }
}
