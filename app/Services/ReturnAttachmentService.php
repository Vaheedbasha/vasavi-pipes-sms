<?php

namespace App\Services;

use App\Exceptions\StockException;
use App\Models\OutwardAttachment;
use App\Models\ReturnAttachment;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

/** Optional supporting files for Department / Supplier Returns (C5). Same rules as Outward attachments. */
class ReturnAttachmentService
{
    /** @param  Model  $owner  a DepartmentReturn or SupplierReturn (must have an `attachments()` morph relation) */
    public static function attachStored(Model $owner, string $path, string $originalName, User $actor): ReturnAttachment
    {
        Gate::forUser($actor)->authorize('update', $owner);

        $disk = Storage::disk(OutwardAttachment::DISK);

        try {
            if (! $disk->exists($path)) {
                throw new StockException('The uploaded file could not be found.');
            }

            $mime = $disk->mimeType($path);
            $size = $disk->size($path);

            if (! in_array($mime, OutwardAttachment::MIMES, true)) {
                throw new StockException('Only PDF, JPG or PNG attachments are allowed.');
            }

            if ($size > OutwardAttachment::MAX_KB * 1024) {
                throw new StockException('An attachment may not exceed 5 MB.');
            }

            if ($owner->attachments()->count() >= OutwardAttachment::MAX_FILES) {
                throw new StockException('At most '.OutwardAttachment::MAX_FILES.' attachments are allowed.');
            }
        } catch (StockException $e) {
            $disk->delete($path);
            throw $e;
        }

        $display = mb_substr(preg_replace('/[^\w .()\-]/u', '_', basename($originalName)) ?: 'attachment', 0, 180);

        return $owner->attachments()->create([
            'original_name' => $display,
            'path' => $path,
            'mime_type' => $mime,
            'size' => $size,
            'uploaded_by' => $actor->getKey(),
        ]);
    }
}
