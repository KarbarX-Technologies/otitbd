<?php

namespace App\Support\Backup;

use App\Support\Backup\Destinations\BackupDestination;
use App\Support\Backup\Destinations\DropboxDestination;
use App\Support\Backup\Destinations\LocalDestination;
use App\Support\Backup\Destinations\R2Destination;
use App\Support\R2;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;

/**
 * Whole-database backups: pg_dump (PostgreSQL's own compressed format) on the server,
 * checked, then copied to R2 and Dropbox when they are switched on, and old copies cleaned
 * up per place. The database password goes to pg_dump through its environment, so it never
 * shows in the server's process list.
 */
final class DatabaseBackup
{
    public static function dir(): string
    {
        return storage_path('app/backups');
    }

    public function state(): BackupState
    {
        return new BackupState(self::dir().'/state.json');
    }

    public function local(): LocalDestination
    {
        return new LocalDestination(self::dir());
    }

    /** @return array<string, BackupDestination> every place that is switched on, the server disk first */
    public function destinations(): array
    {
        $settings = BackupSettings::all();
        $destinations = ['local' => $this->local()];

        if ($settings['r2_enabled'] && R2::configured()) {
            $destinations['r2'] = new R2Destination;
        }
        if ($settings['dropbox_enabled'] && BackupSettings::dropboxConnected()) {
            $destinations['dropbox'] = new DropboxDestination(Dropbox::fromSettings(), $settings['dropbox_folder']);
        }

        return $destinations;
    }

    /**
     * Dump, check, copy, clean up. A failed copy does not fail the backup (the server copy
     * exists); it is reported in errors.
     *
     * @return array{name: string, size: int, uploaded: list<string>, errors: list<string>}
     */
    public function backup(): array
    {
        File::ensureDirectoryExists(self::dir());
        $name = BackupFile::make(CarbonImmutable::now());
        $path = self::dir().'/'.$name;
        $this->dump($path);

        $uploaded = [];
        $errors = [];
        foreach ($this->destinations() as $key => $destination) {
            if ($key === 'local') {
                continue;
            }
            try {
                $destination->put($path, $name);
                $uploaded[] = $key;
            } catch (Throwable $e) {
                $errors[] = $destination->label().': '.mb_substr($e->getMessage(), 0, 300);
            }
        }

        return ['name' => $name, 'size' => (int) File::size($path), 'uploaded' => $uploaded, 'errors' => [...$errors, ...$this->prune()]];
    }

    /** @return list<string> errors */
    public function prune(): array
    {
        $settings = BackupSettings::all();
        $days = ['local' => $settings['local_keep_days'], 'r2' => $settings['r2_keep_days'], 'dropbox' => $settings['dropbox_keep_days']];
        $errors = [];

        foreach ($this->destinations() as $key => $destination) {
            try {
                foreach (BackupRetention::toDelete($destination->list(), $days[$key], CarbonImmutable::now()) as $old) {
                    $destination->delete($old);
                }
            } catch (Throwable $e) {
                $errors[] = $destination->label().': '.mb_substr($e->getMessage(), 0, 300);
            }
        }

        return $errors;
    }

    /**
     * Delete one run from the history and its file from every place that is switched on.
     * A failed run has no file: only its row goes. A copy that cannot be deleted is
     * reported; the row goes anyway (cleanup removes the copy when it is old enough).
     *
     * @return list<string> errors
     */
    public function deleteRun(string $at): array
    {
        $run = collect($this->state()->read()['history'])->firstWhere('at', $at);
        if ($run === null) {
            throw new RuntimeException('Unknown backup run.');
        }

        $name = $run['file'] ?? null;
        $errors = [];
        if (is_string($name) && BackupFile::valid($name)) {
            foreach ($this->destinations() as $destination) {
                try {
                    $destination->delete($name);
                } catch (Throwable $e) {
                    $errors[] = $destination->label().': '.mb_substr($e->getMessage(), 0, 300);
                }
            }
        }

        $this->state()->update(function (array $data) use ($at): array {
            $data['history'] = array_values(array_filter($data['history'], fn (array $entry): bool => ($entry['at'] ?? null) !== $at));

            return $data;
        });

        return $errors;
    }

    /**
     * Replace the whole database with a backup. A safety copy of the current database is
     * taken first, the site is down while it runs, and migrations then bring an older
     * backup up to the code.
     *
     * @return array{safety: string}
     */
    public function restore(string $from, string $name): array
    {
        $destination = $this->destinations()[$from] ?? null;
        if (! BackupFile::valid($name) || $destination === null) {
            throw new RuntimeException('Unknown backup file or place.');
        }

        File::ensureDirectoryExists(self::dir());
        $file = $from === 'local' ? $this->local()->path($name) : self::dir().'/restore-download-'.getmypid().'.dump';

        try {
            if ($from !== 'local') {
                $destination->fetch($name, $file);
            }
            $this->verify($file);

            $safety = BackupFile::make(CarbonImmutable::now(), BackupFile::SAFETY_PREFIX);
            $this->dump(self::dir().'/'.$safety);

            Artisan::call('down', ['--retry' => 60]);
            try {
                // A clean slate: a table made after the backup would otherwise stay behind.
                Schema::dropAllTables();
                $this->run(['pg_restore', '--no-owner', '--no-acl', '--single-transaction', ...$this->connection(), $file]);
                Artisan::call('migrate', ['--force' => true]);
            } finally {
                Artisan::call('up');
            }

            return ['safety' => $safety];
        } finally {
            if ($from !== 'local') {
                File::delete($file);
            }
        }
    }

    private function dump(string $path): void
    {
        $part = $path.'.part';
        try {
            $this->run(['pg_dump', '--format=custom', '--compress=6', '--no-owner', '--no-acl', '--file='.$part, ...$this->connection()]);
            $this->verify($part);
            File::move($part, $path);
        } finally {
            File::delete($part);
        }
    }

    /** The file is a complete PostgreSQL dump that holds the app's own tables. */
    private function verify(string $path): void
    {
        $contents = $this->run(['pg_restore', '--list', $path]);

        if (! preg_match('/TABLE public migrations\b/', $contents)) {
            throw new RuntimeException('The backup file is not a complete dump of this database.');
        }
    }

    /** @param  list<string>  $command */
    private function run(array $command): string
    {
        $result = Process::timeout(3600)->env(['PGPASSWORD' => (string) config('database.connections.pgsql.password')])->run($command);

        if (! $result->successful()) {
            throw new RuntimeException(trim(mb_substr($result->errorOutput(), 0, 500)) ?: 'Command failed: '.$command[0]);
        }

        return $result->output();
    }

    /** @return list<string> */
    private function connection(): array
    {
        $db = config('database.connections.pgsql');

        return [
            '--host='.$db['host'],
            '--port='.$db['port'],
            '--username='.$db['username'],
            '--dbname='.$db['database'],
        ];
    }
}
