<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\Storage;
use LogicException;

/** Optional supporting file for a Department Return or Supplier Return (private disk only). */
class ReturnAttachment extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Attachments cannot be edited.'));
        static::deleting(function (ReturnAttachment $attachment) {
            $owner = $attachment->attachable()->first();

            if ($owner && $owner->status->value !== 'draft') {
                throw new LogicException('Attachments of a submitted return cannot be removed.');
            }
        });

        static::deleted(fn (ReturnAttachment $attachment) => Storage::disk(OutwardAttachment::DISK)->delete($attachment->path));
    }

    public function attachable(): MorphTo
    {
        return $this->morphTo();
    }
}
