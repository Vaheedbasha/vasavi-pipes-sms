<?php

namespace App\Services;

use App\Enums\ApprovalStatus;
use App\Enums\VoucherStatus;
use App\Models\Category;
use App\Models\InwardTransaction;
use App\Models\Item;
use App\Models\ItemBalance;
use App\Models\OpeningStock;
use App\Models\OutwardVoucher;
use App\Models\Supplier;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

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
        if (! $actor->canSeeMoney()) {
            throw new AuthorizationException('Stock valuation is Admin-only.');
        }

        return bcadd((string) ItemBalance::query()->sum('stock_value'), '0', 2);
    }

    /**
     * Items waiting on the Admin.
     *
     * @return array{categories: int, items: int, suppliers: int}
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

    /**
     * This month, week by week: what came in (posted Inward) against what went out (posted Outward).
     * Admin gets value; everyone else gets voucher counts (quantities cannot be added across UOMs, and money is Admin-only).
     * The figure for a non-admin is a COUNT in SQL; no value column is ever selected for them.
     *
     * @return array{weeks: list<string>, inward: list<float>, outward: list<float>, inward_total: float, outward_total: float, by: string}
     */
    public static function monthFlow(User $user, ?CarbonImmutable $on = null): array
    {
        $on ??= CarbonImmutable::today();
        $from = $on->startOfMonth();
        $to = $on->endOfMonth();
        $admin = $user->canSeeMoney();
        $weeks = (int) ceil($from->daysInMonth / 7);

        $bucket = fn (string $dateCol) => "FLOOR((DAY({$dateCol}) - 1) / 7)";
        $series = function (string $lines, string $head, string $fk, string $dateCol, string $valueCol) use ($admin, $from, $to, $bucket, $weeks) {
            $measure = $admin ? "SUM(l.{$valueCol})" : 'COUNT(DISTINCT h.id)';
            $rows = DB::table("{$lines} as l")->join("{$head} as h", 'h.id', '=', "l.{$fk}")
                ->where('h.status', 'posted')->whereBetween("h.{$dateCol}", [$from->toDateString(), $to->toDateString()])
                ->selectRaw($bucket("h.{$dateCol}").' AS w, '.$measure.' AS v')->groupBy('w')->pluck('v', 'w');

            return array_map(fn ($w) => (float) ($rows[$w] ?? 0), range(0, $weeks - 1));
        };

        $inward = $series('inward_lines', 'inward_transactions', 'inward_transaction_id', 'transaction_date', 'line_total');
        $outward = $series('outward_lines', 'outward_vouchers', 'outward_voucher_id', 'transaction_date', 'issue_value');

        $labels = [];
        for ($w = 0; $w < $weeks; $w++) {
            $start = $w * 7 + 1;
            $end = min($start + 6, $from->daysInMonth);
            $labels[] = $start === $end ? $from->format('j M') : $start.'–'.$end.' '.$from->format('M');
        }

        return [
            'weeks' => $labels,
            'inward' => $inward,
            'outward' => $outward,
            'inward_total' => array_sum($inward),
            'outward_total' => array_sum($outward),
            'by' => $admin ? 'value' : 'vouchers',
        ];
    }
}
