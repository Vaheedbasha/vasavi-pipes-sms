<?php

namespace App\Concerns;

use App\Services\RecycleBin;

/** Deleting a DRAFT voucher stores a restorable snapshot in the Recycle Bin. Posted vouchers are never deletable. */
trait Recyclable
{
    public static function bootRecyclable(): void
    {
        static::deleting(function ($model) {
            $status = $model->getRawOriginal('status');
            if ($status === 'draft') {
                RecycleBin::capture($model);
            }
        });
    }
}
