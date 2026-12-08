<?php

namespace App\Console\Commands;

use App\Services\BackupService;
use App\Services\LegacyLedgerPurge;
use Illuminate\Console\Command;

class PurgeLegacyLedger extends Command
{
    protected $signature = 'sms:purge-legacy-ledger
        {--force : Apply the changes (the default is a dry run that changes nothing)}
        {--drop-uncovered : Also remove Outward lines that can no longer be covered once the rows are gone}';

    protected $description = 'Remove ledger rows left by the removed Returns / Stock Adjustment modules and rebuild stock, WAC and Outward values.';

    public function handle(): int
    {
        $apply = (bool) $this->option('force');
        $drop = (bool) $this->option('drop-uncovered');

        $this->info($apply ? 'APPLYING the purge.' : 'Dry run (nothing will be changed).');

        if ($apply) {
            $this->warn('This permanently deletes ledger history and rewrites later stock/value rows. A backup is taken first.');
            if ($this->input->isInteractive() && ! $this->confirm('Continue?', false)) {
                $this->line('Cancelled.');

                return self::FAILURE;
            }

            $backup = BackupService::run();
            $this->info("Backup {$backup['name']} created on disk \"".BackupService::disk().'".');
        }

        $r = LegacyLedgerPurge::run($apply, $drop);

        $this->line("Rows from removed modules: {$r['legacy_rows']} ".($r['by_type'] ? json_encode($r['by_type']) : ''));

        if ($r['legacy_rows'] > 0) {
            $this->line("Items replayed: {$r['items']}; ledger rows rewritten: {$r['rewritten']}; Outward line values refreshed: {$r['outward_lines_refreshed']}");
        }

        if ($r['uncovered'] !== []) {
            $this->table(['Movement', 'Item', 'Voucher', 'Quantity out', 'Stock available'], array_map(fn ($u) => [$u['movement_id'], $u['item'], $u['voucher'] ?? '-', $u['quantity'], $u['available']], $r['uncovered']));
        }

        if ($r['dropped_lines'] > 0) {
            $this->warn("Outward lines removed: {$r['dropped_lines']}; vouchers removed: ".($r['removed_vouchers'] ? implode(', ', $r['removed_vouchers']) : 'none'));
            if ($r['attachments']) {
                $this->line('Attachment files left on disk (database rows removed): '.implode(', ', $r['attachments']));
            }
        }

        $r['blocked'] ? $this->error($r['message']) : $this->info($r['message']);

        return $r['blocked'] ? self::FAILURE : self::SUCCESS;
    }
}
