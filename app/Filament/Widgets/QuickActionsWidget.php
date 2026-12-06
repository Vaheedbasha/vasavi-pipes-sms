<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\DepartmentReturns\DepartmentReturnResource;
use App\Filament\Resources\InwardTransactions\InwardTransactionResource;
use App\Filament\Resources\OutwardVouchers\OutwardVoucherResource;
use App\Filament\Resources\StockVerifications\StockVerificationResource;
use App\Filament\Resources\SupplierReturns\SupplierReturnResource;
use Filament\Widgets\Widget;

class QuickActionsWidget extends Widget
{
    protected static ?int $sort = 2;

    protected static bool $isLazy = false;

    protected string $view = 'filament.widgets.quick-actions';

    protected int|string|array $columnSpan = 'full';

    /** @return array<int, array{label: string, url: string}> */
    public function getActions(): array
    {
        return [
            ['label' => 'New Inward', 'url' => InwardTransactionResource::getUrl('create')],
            ['label' => 'New Outward', 'url' => OutwardVoucherResource::getUrl('create')],
            ['label' => 'Department Return', 'url' => DepartmentReturnResource::getUrl('create')],
            ['label' => 'Supplier Return', 'url' => SupplierReturnResource::getUrl('create')],
            ['label' => 'Stock Verification', 'url' => StockVerificationResource::getUrl('create')],
        ];
    }
}
