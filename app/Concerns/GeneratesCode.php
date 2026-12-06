<?php

namespace App\Concerns;

/**
 * System-generated, unique master code derived from the primary key (race-free).
 * Models define public const CODE_PREFIX (e.g. 'DEP').
 */
trait GeneratesCode
{
    public static function bootGeneratesCode(): void
    {
        static::created(function ($model) {
            $model->forceFill(['code' => sprintf('%s-%04d', static::CODE_PREFIX, $model->getKey())])->saveQuietly();
        });
    }
}
