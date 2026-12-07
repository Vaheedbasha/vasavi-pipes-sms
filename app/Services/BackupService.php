<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

/**
 * Pure-PHP database + uploaded-files backup (works on shared hosting without mysqldump).
 * Output is one zip: database.sql + files/. Written to the BACKUP_DISK (local by default, R2 later).
 */
class BackupService
{
    public const STATEMENT_END = "\n-- ;;\n";

    public static function disk(): string
    {
        return (string) config('filesystems.backup_disk', 'backups');
    }

    /** @return array{name: string, size: int, tables: int, rows: int} */
    public static function run(): array
    {
        $work = storage_path('app/backup-tmp/'.uniqid('b', true));
        mkdir($work, 0775, true);

        try {
            $sqlPath = $work.'/database.sql';
            $stats = self::dumpDatabase($sqlPath);

            $name = 'vasavi-backup-'.now()->format('Ymd-His').'.zip';
            $zipPath = $work.'/'.$name;
            $zip = new ZipArchive;
            if ($zip->open($zipPath, ZipArchive::CREATE) !== true) {
                throw new RuntimeException('Could not create the backup archive.');
            }
            $zip->addFile($sqlPath, 'database.sql');
            $zip->addFromString('manifest.json', json_encode(['created_at' => now()->toIso8601String(), 'database' => DB::getDatabaseName()] + $stats));

            $files = storage_path('app/private');
            if (is_dir($files)) {
                foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($files, \FilesystemIterator::SKIP_DOTS)) as $f) {
                    if ($f->isFile()) {
                        $zip->addFile($f->getPathname(), 'files/'.str_replace('\\', '/', substr($f->getPathname(), strlen($files) + 1)));
                    }
                }
            }
            $zip->close();

            $stream = fopen($zipPath, 'r');
            Storage::disk(self::disk())->writeStream('db/'.$name, $stream);
            if (is_resource($stream)) {
                fclose($stream);
            }
            $size = filesize($zipPath);

            self::prune();
            AuditLogger::record('backup.created', null, after: ['file' => $name, 'size' => $size, 'disk' => self::disk(), 'tables' => $stats['tables'], 'rows' => $stats['rows']]);

            return ['name' => $name, 'size' => $size, 'tables' => $stats['tables'], 'rows' => $stats['rows']];
        } finally {
            self::rmdir($work);
        }
    }

    /** @return array{tables: int, rows: int, counts: array<string, int>} */
    public static function dumpDatabase(string $path): array
    {
        $pdo = DB::connection()->getPdo();
        $db = DB::getDatabaseName();
        $out = fopen($path, 'w');
        $end = self::STATEMENT_END;

        fwrite($out, "SET FOREIGN_KEY_CHECKS=0{$end}SET NAMES utf8mb4{$end}SET SQL_MODE='NO_AUTO_VALUE_ON_ZERO'{$end}");

        $tables = collect(DB::select('SHOW FULL TABLES WHERE Table_type = "BASE TABLE"'))->map(fn ($r) => array_values((array) $r)[0]);
        $rows = 0;
        $counts = [];

        foreach ($tables as $table) {
            $counts[$table] = 0;
            $create = array_values((array) DB::selectOne("SHOW CREATE TABLE `{$table}`"))[1];
            fwrite($out, "DROP TABLE IF EXISTS `{$table}`{$end}{$create}{$end}");

            // Generated columns are recomputed by the database, so they are excluded from INSERTs.
            $columns = collect(DB::select(
                "SELECT COLUMN_NAME AS c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND (GENERATION_EXPRESSION IS NULL OR GENERATION_EXPRESSION = '') ORDER BY ORDINAL_POSITION",
                [$db, $table],
            ))->pluck('c')->all();
            $colList = '`'.implode('`,`', $columns).'`';

            DB::table($table)->select($columns)->orderByRaw('1')->chunk(200, function ($chunk) use ($out, $table, $colList, $pdo, $end, &$rows, &$counts) {
                $values = $chunk->map(fn ($row) => '('.collect((array) $row)->map(fn ($v) => $v === null ? 'NULL' : $pdo->quote((string) $v))->implode(',').')')->implode(",\n");
                fwrite($out, "INSERT INTO `{$table}` ({$colList}) VALUES\n{$values}{$end}");
                $rows += $chunk->count();
                $counts[$table] += $chunk->count();
            });
        }

        fwrite($out, "SET FOREIGN_KEY_CHECKS=1{$end}");
        fclose($out);

        return ['tables' => $tables->count(), 'rows' => $rows, 'counts' => $counts];
    }

    /** Deletes backups older than the retention setting. Returns how many were removed. */
    public static function prune(): int
    {
        $disk = Storage::disk(self::disk());
        $cutoff = now()->subDays(Setting::int('backup_retention_days', 30))->getTimestamp();
        $removed = 0;

        foreach ($disk->files('db') as $file) {
            if (str_ends_with($file, '.zip') && $disk->lastModified($file) < $cutoff) {
                $disk->delete($file);
                $removed++;
            }
        }

        return $removed;
    }

    /**
     * Restore test: loads database.sql into a throw-away database and compares row counts with those recorded in the backup.
     *
     * @return array{ok: bool, tables: int, mismatches: array<string, array{expected: int, restored: int}>}
     */
    public static function verify(string $backupName): array
    {
        $disk = Storage::disk(self::disk());
        $work = storage_path('app/backup-tmp/'.uniqid('v', true));
        mkdir($work, 0775, true);
        // Shared hosting users cannot CREATE DATABASE: set BACKUP_VERIFY_DATABASE to a pre-created, EMPTY scratch database.
        $preset = config('filesystems.backup_verify_database');
        $scratch = $preset ?: DB::getDatabaseName().'_restore_test';
        if ($scratch === DB::getDatabaseName()) {
            throw new RuntimeException('The restore-test database must not be the live database.');
        }

        try {
            file_put_contents($work.'/b.zip', $disk->get('db/'.$backupName));
            $zip = new ZipArchive;
            if ($zip->open($work.'/b.zip') !== true || ($sql = $zip->getFromName('database.sql')) === false || ($manifest = json_decode((string) $zip->getFromName('manifest.json'), true)) === null) {
                throw new RuntimeException('The backup archive is unreadable or has no database.sql.');
            }
            $zip->close();

            if (! $preset) {
                DB::statement("DROP DATABASE IF EXISTS `{$scratch}`");
                DB::statement("CREATE DATABASE `{$scratch}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            }

            $config = config('database.connections.'.config('database.default'));
            config(['database.connections.restore_test' => array_merge($config, ['database' => $scratch])]);
            DB::purge('restore_test');
            $target = DB::connection('restore_test');
            if ($preset) {
                self::emptyDatabase($target);
            }

            foreach (explode(self::STATEMENT_END, $sql) as $statement) {
                if (trim($statement) !== '') {
                    $target->unprepared($statement);
                }
            }

            $mismatches = [];
            // Compared with the counts recorded when the backup was taken (live data keeps changing afterwards).
            $expected = $manifest['counts'] ?? [];
            foreach ($expected as $table => $count) {
                $restored = $target->table($table)->count();
                if ($restored !== (int) $count) {
                    $mismatches[$table] = ['expected' => (int) $count, 'restored' => $restored];
                }
            }

            return ['ok' => $mismatches === [] && $expected !== [], 'tables' => count($expected), 'mismatches' => $mismatches];
        } finally {
            try {
                if ($preset) {
                    self::emptyDatabase(DB::connection('restore_test'));
                } else {
                    DB::statement("DROP DATABASE IF EXISTS `{$scratch}`");
                }
            } catch (\Throwable) {
            }
            DB::purge('restore_test');
            self::rmdir($work);
        }
    }

    private static function emptyDatabase(Connection $c): void
    {
        $c->unprepared('SET FOREIGN_KEY_CHECKS=0');
        foreach ($c->select('SHOW FULL TABLES WHERE Table_type = "BASE TABLE"') as $row) {
            $c->unprepared('DROP TABLE IF EXISTS `'.array_values((array) $row)[0].'`');
        }
        $c->unprepared('SET FOREIGN_KEY_CHECKS=1');
    }

    public static function latest(): ?string
    {
        $files = collect(Storage::disk(self::disk())->files('db'))->filter(fn ($f) => str_ends_with($f, '.zip'))->sort()->values();

        return $files->isEmpty() ? null : basename($files->last());
    }

    private static function rmdir(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $f) {
            $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
        @rmdir($dir);
    }
}
