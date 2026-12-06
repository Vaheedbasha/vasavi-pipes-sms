<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Categories\CategoryResource;
use App\Filament\Resources\DepartmentReturns\DepartmentReturnResource;
use App\Filament\Resources\InwardTransactions\InwardTransactionResource;
use App\Filament\Resources\Items\ItemResource;
use App\Filament\Resources\OpeningStocks\OpeningStockResource;
use App\Filament\Resources\OutwardVouchers\OutwardVoucherResource;
use App\Filament\Resources\StockVerifications\StockVerificationResource;
use App\Filament\Resources\SupplierReturns\SupplierReturnResource;
use App\Filament\Resources\Suppliers\SupplierResource;
use App\Models\DepartmentReturn;
use App\Models\InwardTransaction;
use App\Models\OpeningStock;
use App\Models\OutwardVoucher;
use App\Models\StockVerification;
use App\Models\SupplierReturn;
use App\Services\DashboardData;
use Filament\Resources\Resource;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Auth;

/** Admin: approval queues. Operator: own drafts and pending/rejected submissions. */
class ActionItemsWidget extends Widget
{
    protected static ?int $sort = 2;

    protected static bool $isLazy = false;

    protected string $view = 'filament.widgets.action-items';

    protected int|string|array $columnSpan = 'full';

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $user = Auth::user();

        $drafts = DashboardData::drafts($user, 8)->map(function (array $d) {
            /** @var class-string<resource> $resource */
            $resource = self::resourceFor($d['model']);

            return $d + ['url' => $resource::getUrl('view', ['record' => $d['id']])];
        });

        if ($user->isAdmin()) {
            $p = DashboardData::pendingForAdmin($user);

            return [
                'admin' => true,
                'drafts' => $drafts,
                'queues' => [
                    ['label' => 'Categories awaiting approval', 'count' => $p['categories'], 'url' => CategoryResource::getUrl('index')],
                    ['label' => 'Items awaiting approval', 'count' => $p['items'], 'url' => ItemResource::getUrl('index')],
                    ['label' => 'Suppliers awaiting approval', 'count' => $p['suppliers'], 'url' => SupplierResource::getUrl('index')],
                    ['label' => 'Supplier Returns awaiting approval', 'count' => $p['supplier_returns'], 'url' => SupplierReturnResource::getUrl('index')],
                    ['label' => 'Stock Verifications awaiting approval', 'count' => $p['stock_verifications'], 'url' => StockVerificationResource::getUrl('index')],
                ],
                'submissions' => collect(),
            ];
        }

        return ['admin' => false, 'drafts' => $drafts, 'queues' => [], 'submissions' => DashboardData::mySubmissions($user)];
    }

    private static function resourceFor(string $model): string
    {
        return match ($model) {
            OpeningStock::class => OpeningStockResource::class,
            InwardTransaction::class => InwardTransactionResource::class,
            OutwardVoucher::class => OutwardVoucherResource::class,
            DepartmentReturn::class => DepartmentReturnResource::class,
            SupplierReturn::class => SupplierReturnResource::class,
            StockVerification::class => StockVerificationResource::class,
        };
    }
}
