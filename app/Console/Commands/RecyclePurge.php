<?php

namespace App\Console\Commands;

use App\Services\RecycleBin;
use Illuminate\Console\Command;

class RecyclePurge extends Command
{
    protected $signature = 'sms:recycle-purge';

    protected $description = 'Remove Recycle Bin items older than the retention period.';

    public function handle(): int
    {
        $this->info('Purged '.RecycleBin::purgeExpired().' expired Recycle Bin item(s).');

        return self::SUCCESS;
    }
}
