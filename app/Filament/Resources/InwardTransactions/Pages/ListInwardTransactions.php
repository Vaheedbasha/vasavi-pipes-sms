<?php

namespace App\Filament\Resources\InwardTransactions\Pages;

use App\Filament\Resources\InwardTransactions\InwardTransactionResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListInwardTransactions extends ListRecords
{
    protected static string $resource = InwardTransactionResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New Inward')];
    }
}
