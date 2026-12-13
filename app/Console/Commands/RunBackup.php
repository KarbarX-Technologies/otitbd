<?php

namespace App\Console\Commands;

use App\Support\Backup\DatabaseBackup;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Back up the database now, from the server: the same path as "Backup now" on the admin page. */
#[Signature('otitbd:backup')]
#[Description('Back up the database now (server, R2, Dropbox)')]
class RunBackup extends Command
{
    public function handle(DatabaseBackup $backups): int
    {
        if (! $backups->state()->request(['by' => 'cli'])) {
            $this->error('Another backup is already waiting or running.');

            return self::FAILURE;
        }

        return $this->call('otitbd:backup-tick');
    }
}
