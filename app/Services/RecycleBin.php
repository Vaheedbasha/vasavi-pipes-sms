<?php

namespace App\Services;

use App\Models\DepartmentReturn;
use App\Models\InwardTransaction;
use App\Models\OpeningStock;
use App\Models\OutwardVoucher;
use App\Models\RecycleBinItem;
use App\Models\Setting;
use App\Models\StockVerification;
use App\Models\SupplierReturn;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Admin Recycle Bin for deleted DRAFT vouchers. A snapshot (header + lines) is stored at delete time;
 * restore recreates the draft, permanent delete discards the snapshot. Attachments of a deleted draft
 * are not kept (files are removed when a draft is deleted), so they must be re-attached after restore.
 */
class RecycleBin
{
    public const TYPES = [
        OpeningStock::class,
        InwardTransaction::class,
        OutwardVoucher::class,
        DepartmentReturn::class,
        StockVerification::class,
        SupplierReturn::class,
    ];

    public static function modelFor(string $entityType): string
    {
        return in_array($entityType, self::TYPES, true) ? $entityType : throw new StockException('Unknown record type.');
    }

    public static function capture(Model $model): void
    {
        $lines = $model->lines()->get()->map(fn (Model $l) => $l->getAttributes())->all();

        RecycleBinItem::create([
            'entity_type' => $model->getMorphClass(),
            'original_id' => $model->getKey(),
            'label' => (string) ($model->code ?? '#'.$model->getKey()),
            'payload' => ['header' => $model->getAttributes(), 'lines' => $lines, 'lines_table' => $model->lines()->getRelated()->getTable()],
            'deleted_by' => Auth::id(),
        ]);

        AuditLogger::record('recyclebin.captured', null, after: ['type' => $model->getMorphClass(), 'code' => $model->code ?? null]);
    }

    public static function restore(RecycleBinItem $item, User $actor): void
    {
        self::admin($actor);
        $class = self::modelFor($item->entity_type);
        $table = (new $class)->getTable();
        $payload = $item->payload;

        try {
            DB::transaction(function () use ($table, $payload, $item) {
                DB::table($table)->insert($payload['header']);
                foreach ($payload['lines'] as $line) {
                    DB::table($payload['lines_table'])->insert($line);
                }
                $item->delete();
            });
        } catch (QueryException $e) {
            throw new StockException('This draft cannot be restored because related data has changed or its number is already used (for example an invoice number, item or supplier).');
        }

        AuditLogger::record('recyclebin.restored', null, after: ['type' => $item->entity_type, 'code' => $item->label], actor: $actor);
    }

    public static function destroy(RecycleBinItem $item, User $actor): void
    {
        self::admin($actor);
        AuditLogger::record('recyclebin.permanently_deleted', null, before: ['type' => $item->entity_type, 'code' => $item->label], actor: $actor);
        $item->delete();
    }

    /** Drops snapshots older than the configured retention. Returns the number purged. */
    public static function purgeExpired(): int
    {
        $days = Setting::int('recycle_retention_days', 30);

        return RecycleBinItem::query()->where('deleted_at', '<', now()->subDays($days))->delete();
    }

    private static function admin(User $actor): void
    {
        if (! $actor->isAdmin()) {
            throw new AuthorizationException('The Recycle Bin is Admin-only.');
        }
    }
}
