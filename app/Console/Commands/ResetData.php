<?php

namespace App\Console\Commands;

use App\Services\BackupService;
use App\Services\DemoDataManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/** One-time clear-out before real use. Deliberately command-line only: it deletes posted transactions. */
class ResetData extends Command
{
    private const CONFIRMATION = 'DELETE ALL DATA';

    protected $signature = 'sms:reset-data';

    protected $description = 'Back up, then delete ALL items, suppliers, categories, departments, machines, stock and vouchers. Users, units and settings are kept.';

    public function handle(): int
    {
        $this->warn('This permanently deletes every record below, including anything real:');
        $this->table(['Records', 'Count'], collect([
            'Items' => 'items', 'Suppliers' => 'suppliers', 'Categories' => 'categories', 'Departments' => 'departments',
            'Machines' => 'machines', 'Opening stock' => 'opening_stocks', 'Inward' => 'inward_transactions', 'Outward' => 'outward_vouchers',
        ])->map(fn (string $table, string $label) => [$label, DB::table($table)->count()])->values()->all());
        $this->line('Kept: users (except the demo operator), units of measure, settings and the Audit Trail.');

        if ($this->ask('Type '.self::CONFIRMATION.' to continue') !== self::CONFIRMATION) {
            $this->info('Nothing was changed.');

            return self::FAILURE;
        }

        try {
            $backup = BackupService::run();
        } catch (Throwable $e) {
            $this->error('The backup failed, so nothing was deleted: '.$e->getMessage());

            return self::FAILURE;
        }
        $this->info("Backup saved: {$backup['name']}");

        DemoDataManager::reset();
        $this->info('All business data deleted. The system is ready for real data.');

        return self::SUCCESS;
    }
}
