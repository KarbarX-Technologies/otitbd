<?php

namespace App\Console\Commands;

use App\Support\Backup\BackupFile;
use App\Support\Backup\DatabaseBackup;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

/**
 * Replace the WHOLE database with a backup. Only from the server, after typing the file
 * name again: never from a button on the website.
 */
#[Signature('otitbd:backup-restore {file : e.g. otitbd-db-2026-12-14_030000.dump} {--from=local : Where the file is: local, r2 or dropbox}')]
#[Description('Replace the whole database with a backup (asks to confirm)')]
class RestoreBackup extends Command
{
    public function handle(DatabaseBackup $backups): int
    {
        $file = (string) $this->argument('file');
        $from = (string) $this->option('from');

        if (! BackupFile::valid($file) || ! array_key_exists($from, $backups->destinations())) {
            $this->error('Unknown backup file, or that place is not switched on.');

            return self::FAILURE;
        }

        $this->warn("This replaces the WHOLE database with {$file} from {$from}. A safety copy of the current database is taken first.");
        if ($this->ask('Type the file name again to go ahead') !== $file) {
            $this->error('Not restored.');

            return self::FAILURE;
        }

        try {
            $result = $backups->restore($from, $file);
        } catch (Throwable $e) {
            $this->error('Restore failed: '.$e->getMessage());

            return self::FAILURE;
        }

        $backups->state()->update(function (array $data) use ($file, $from, $result): array {
            array_unshift($data['history'], ['by' => 'cli-restore', 'status' => 'ok', 'file' => $file, 'message' => "Restored from {$from}; safety copy {$result['safety']}", 'at' => now()->toIso8601String()]);

            return $data;
        });
        $this->info("Restored. Safety copy of the replaced database: {$result['safety']}");

        return self::SUCCESS;
    }
}
