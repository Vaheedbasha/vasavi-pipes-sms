<?php

namespace App\Concerns;

use App\Services\AuditLogger;

/**
 * Records create/update/delete of a model in the append-only audit log.
 * Hidden attributes (e.g. passwords) are never written to the log.
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(function ($model) {
            AuditLogger::record(static::auditName().'.created', $model, after: $model->auditSnapshot($model->getAttributes()));
        });

        static::updated(function ($model) {
            $changes = $model->getChanges();
            unset($changes['updated_at']);

            if ($changes === []) {
                return;
            }

            $before = array_intersect_key($model->getOriginal(), $changes);

            AuditLogger::record(
                static::auditName().'.updated',
                $model,
                $model->auditSnapshot($before),
                $model->auditSnapshot($changes),
            );
        });

        static::deleted(function ($model) {
            AuditLogger::record(static::auditName().'.deleted', $model, before: $model->auditSnapshot($model->getAttributes()));
        });
    }

    protected static function auditName(): string
    {
        return strtolower(class_basename(static::class));
    }

    /** @param array<string, mixed> $attributes */
    protected function auditSnapshot(array $attributes): array
    {
        return array_diff_key($attributes, array_flip($this->getHidden()), ['updated_at' => 1, 'created_at' => 1]);
    }
}
