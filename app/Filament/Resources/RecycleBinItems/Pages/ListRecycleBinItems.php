<?php

namespace App\Filament\Resources\RecycleBinItems\Pages;

use App\Filament\Resources\RecycleBinItems\RecycleBinItemResource;
use Filament\Resources\Pages\ListRecords;

class ListRecycleBinItems extends ListRecords
{
    protected static string $resource = RecycleBinItemResource::class;

    public function getSubheading(): ?string
    {
        return 'Deleted draft vouchers. Restore brings the draft back (re-attach any files); permanent delete cannot be undone. Items are purged automatically after the retention period in Settings.';
    }
}
