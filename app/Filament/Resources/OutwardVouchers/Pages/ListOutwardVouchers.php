<?php

namespace App\Filament\Resources\OutwardVouchers\Pages;

use App\Filament\Resources\OutwardVouchers\OutwardVoucherResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListOutwardVouchers extends ListRecords
{
    protected static string $resource = OutwardVoucherResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New Outward')];
    }
}
