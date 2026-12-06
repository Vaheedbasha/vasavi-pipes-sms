<?php

namespace App\Filament\Support;

use App\Models\OutwardAttachment;
use Filament\Forms\Components\FileUpload;

/** The optional attachment upload shared by Department Returns and Supplier Returns (C5). */
class ReturnAttachmentField
{
    public static function make(): FileUpload
    {
        return FileUpload::make('new_attachments')->label('Supporting files (optional)')
            ->multiple()->maxFiles(OutwardAttachment::MAX_FILES)->maxSize(OutwardAttachment::MAX_KB)
            ->acceptedFileTypes(OutwardAttachment::MIMES)
            ->disk(OutwardAttachment::DISK)->directory('return-attachments')->visibility('private')
            ->storeFileNamesIn('attachment_names')
            ->previewable(false)->downloadable(false)->openable(false)
            ->visible(fn (string $operation): bool => $operation !== 'view')
            ->helperText('PDF, JPG or PNG, up to 5 MB each, up to 5 files. Not required.')
            ->columnSpanFull();
    }
}
