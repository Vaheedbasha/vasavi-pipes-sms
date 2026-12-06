<?php

namespace App\Filament\Concerns;

use App\Exceptions\StockException;
use App\Services\ReturnAttachmentService;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/** Moves the uploaded private files out of the form data and registers them after the return is saved. */
trait SavesReturnAttachments
{
    /** @var array<string, string> stored path => original file name */
    protected array $pendingAttachments = [];

    /** @param  array<string, mixed>  $data */
    protected function stashAttachments(array $data): array
    {
        $names = (array) ($data['attachment_names'] ?? []);

        foreach (array_filter((array) ($data['new_attachments'] ?? [])) as $path) {
            $this->pendingAttachments[$path] = (string) ($names[$path] ?? basename($path));
        }

        unset($data['new_attachments'], $data['attachment_names']);

        return $data;
    }

    protected function persistAttachments(Model $owner): void
    {
        foreach ($this->pendingAttachments as $path => $name) {
            try {
                ReturnAttachmentService::attachStored($owner, $path, $name, Auth::user());
            } catch (StockException $e) {
                Notification::make()->title('Attachment rejected')->body($e->getMessage())->danger()->send();
            }
        }

        $this->pendingAttachments = [];
    }
}
