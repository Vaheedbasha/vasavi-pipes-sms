<?php

namespace App\Models;

use App\Enums\VoucherStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use LogicException;

/** Metadata for a privately stored voucher attachment. Files live on the private disk only. */
class OutwardAttachment extends Model
{
    public const UPDATED_AT = null;

    public const DISK = 'local';

    /** Largest PDF, in KB. */
    public const MAX_KB = 5120;

    /** Largest JPG/PNG upload, in KB. Pictures are shrunk and stored as a small PDF (see AttachmentCompressor). */
    public const MAX_IMAGE_KB = 10240;

    public const MAX_FILES = 5;

    public const MIMES = ['application/pdf', 'image/jpeg', 'image/png'];

    protected $guarded = [];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Attachments cannot be edited.'));

        static::deleting(function (OutwardAttachment $attachment) {
            if ($attachment->outwardVoucher()->first()?->status !== VoucherStatus::Draft) {
                throw new LogicException('Attachments of a posted Outward voucher cannot be removed.');
            }
        });

        static::deleted(fn (OutwardAttachment $attachment) => Storage::disk(self::DISK)->delete($attachment->path));
    }

    public function outwardVoucher(): BelongsTo
    {
        return $this->belongsTo(OutwardVoucher::class);
    }

    /** Human size: a tiny file reads "<1 KB" instead of "0 KB". */
    public function sizeLabel(): string
    {
        return $this->size < 1024 ? '<1 KB' : number_format($this->size / 1024, 0).' KB';
    }
}
