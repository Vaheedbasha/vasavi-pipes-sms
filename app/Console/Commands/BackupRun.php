<?php

namespace App\Console\Commands;

use App\Services\BackupService;
use Illuminate\Console\Command;

class BackupRun extends Command
{
    protected $signature = 'sms:backup';

    protected $description = 'Create a database + uploads backup on the configured backup disk (local or Cloudflare R2).';

    public function handle(): int
    {
        $r = BackupService::run();
        $this->info(sprintf('Backup %s created: %d tables, %d rows, %s KB on disk "%s".', $r['name'], $r['tables'], $r['rows'], number_format($r['size'] / 1024, 1), BackupService::disk()));

        return self::SUCCESS;
    }
}
