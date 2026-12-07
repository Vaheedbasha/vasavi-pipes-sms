<?php

namespace App\Services;

use App\Enums\ApprovalStatus;
use App\Enums\SupplierReturnStatus;
use App\Enums\VerificationStatus;
use App\Enums\VoucherStatus;
use App\Models\Category;
use App\Models\DepartmentReturn;
use App\Models\InwardTransaction;
use App\Models\Item;
use App\Models\ItemBalance;
use App\Models\OpeningStock;
use App\Models\OutwardVoucher;
use App\Models\StockVerification;
use App\Models\Supplier;
use App\Models\SupplierReturn;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Operational dashboard figures. Quantity-only for everyone; monetary valuation is Admin-only and
 * refused for anyone else at this layer (not just hidden in the view).
 */
class DashboardData
{
    /** Approved, active items with a reorder threshold whose stock is at or below it. */
    public static function lowStockQuery(): Builder
    {
        return Item::query()->selectable()
            ->where('min_stock', '>', 0)
            ->whereRaw('COALESCE((SELECT quantity FROM item_balances WHERE item_balances.item_id = items.id), 0) <= items.min_stock');
    }

    public static function lowStockCount(): int
    {
        return self::lowStockQuery()->count();
    }

    public static function itemCount(): int
    {
        return Item::query()->selectable()->count();
    }

    public static function stockValuation(User $actor): string
    {
        if (! $actor->isAdmin()) {
            throw new AuthorizationException('Stock valuation is Admin-only.');
        }

        return bcadd((string) ItemBalance::query()->sum('stock_value'), '0', 2);
    }

    /**
     * Items waiting on the Admin.
     *
     * @return array{categories: int, items: int, suppliers: int, supplier_returns: int, stock_verifications: int}
     */
    public static function pendingForAdmin(User $actor): array
    {
        if (! $actor->isAdmin()) {
            throw new AuthorizationException('Approval queues are Admin-only.');
        }

        $pending = ApprovalStatus::PendingApproval->value;

        return [
            'categories' => Category::query()->where('status', $pending)->count(),
            'items' => Item::query()->where('status', $pending)->count(),
            'suppliers' => Supplier::query()->where('status', $pending)->count(),
            'supplier_returns' => SupplierReturn::query()->where('status', SupplierReturnStatus::PendingApproval->value)->count(),
            'stock_verifications' => StockVerification::query()->where('status', VerificationStatus::PendingApproval->value)->count(),
        ];
    }

    /**
     * The newest records waiting on the Admin, per queue, so the dashboard can link to each one.
     *
     * @return array<string, Collection<int, array{id: int, code: string, name: ?string, by: ?string}>>
     */
    public static function pendingRecordsForAdmin(User $actor, int $limit = 5): array
    {
        if (! $actor->isAdmin()) {
            throw new AuthorizationException('Approval queues are Admin-only.');
        }

        $pick = fn (string $model, string $status, bool $named) => $model::query()
            ->where('status', $status)->with('creator:id,name')->latest('id')->limit($limit)->get()
            ->map(fn ($m) => ['id' => $m->getKey(), 'code' => (string) $m->code, 'name' => $named ? $m->name : null, 'by' => $m->creator?->name]);

        $pending = ApprovalStatus::PendingApproval->value;

        return [
            'categories' => $pick(Category::class, $pending, true),
            'items' => $pick(Item::class, $pending, true),
            'suppliers' => $pick(Supplier::class, $pending, true),
            'supplier_returns' => $pick(SupplierReturn::class, SupplierReturnStatus::PendingApproval->value, false),
            'stock_verifications' => $pick(StockVerification::class, VerificationStatus::PendingApproval->value, false),
        ];
    }

    /**
     * Master records the user submitted that are still pending or were rejected.
     *
     * @return Collection<int, array{type: string, name: string, status: string, reason: ?string}>
     */
    public static function mySubmissions(User $user): Collection
    {
        $open = [ApprovalStatus::PendingApproval->value, ApprovalStatus::Rejected->value];

        return collect([['Category', Category::class], ['Item', Item::class], ['Supplier', Supplier::class]])
            ->flatMap(fn (array $def) => $def[1]::query()->where('created_by', $user->getKey())->whereIn('status', $open)->latest('id')->limit(10)->get()
                ->map(fn ($m) => [
                    'type' => $def[0],
                    'name' => $m->name,
                    'status' => $m->status->label(),
                    'reason' => $m->status === ApprovalStatus::Rejected ? $m->rejection_reason : null,
                ]));
    }

    /**
     * Draft transactions (the user's own; Admin sees everyone's).
     *
     * @return Collection<int, array{type: string, code: string, id: int, model: string, date: ?string}>
     */
    public static function drafts(User $user, int $limit = 10): Collection
    {
        $defs = [
            ['Opening Stock', OpeningStock::class, VoucherStatus::Draft->value, 'transaction_date'],
            ['Inward', InwardTransaction::class, VoucherStatus::Draft->value, 'transaction_date'],
            ['Outward', OutwardVoucher::class, VoucherStatus::Draft->value, 'transaction_date'],
            ['Department Return', DepartmentReturn::class, VoucherStatus::Draft->value, 'transaction_date'],
            ['Supplier Return', SupplierReturn::class, SupplierReturnStatus::Draft->value, 'created_at'],
            ['Stock Verification', StockVerification::class, VerificationStatus::Draft->value, 'count_date'],
        ];

        return collect($defs)
            ->flatMap(fn (array $d) => $d[1]::query()
                ->where('status', $d[2])
                ->when(! $user->isAdmin(), fn ($q) => $q->where('created_by', $user->getKey()))
                ->latest('id')->limit($limit)->get()
                ->map(fn ($m) => ['type' => $d[0], 'code' => $m->code, 'id' => $m->getKey(), 'model' => $d[1], 'date' => $m->{$d[3]}?->format('d M Y'), 'sort' => $m->created_at]))
            ->sortByDesc('sort')->take($limit)->values()
            ->map(fn (array $r) => array_diff_key($r, ['sort' => 1]));
    }
}
