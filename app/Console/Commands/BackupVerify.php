<?php

namespace App\Console\Commands;

use App\Services\BackupService;
use Illuminate\Console\Command;

class BackupVerify extends Command
{
    protected $signature = 'sms:backup-verify {file? : Backup file name (defaults to the latest)}';

    protected $description = 'Restore test: load a backup into a throw-away database and compare row counts with the live data.';

    public function handle(): int
    {
        $file = $this->argument('file') ?: BackupService::latest();
        if (! $file) {
            $this->error('No backup found. Run sms:backup first.');

            return self::FAILURE;
        }

        $r = BackupService::verify($file);
        if ($r['ok']) {
            $this->info("Restore test passed for {$file}: {$r['tables']} tables restored with matching row counts.");

            return self::SUCCESS;
        }

        $this->error('Restore test FAILED. Mismatched tables:');
        foreach ($r['mismatches'] as $t => $m) {
            $this->line("  {$t}: expected {$m['expected']} / restored {$m['restored']}");
        }

        return self::FAILURE;
    }
}
