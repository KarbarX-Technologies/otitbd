<?php

namespace App\Support\Backup\Destinations;

use Carbon\CarbonImmutable;

/** A place a backup file is copied to: the server disk, R2 or Dropbox. */
interface BackupDestination
{
    public function key(): string;

    public function label(): string;

    /** Copy a local file up under $name. */
    public function put(string $localPath, string $name): void;

    /** @return list<array{name: string, size: int, time: CarbonImmutable}> newest first */
    public function list(): array;

    /** Copy $name down to $localPath. */
    public function fetch(string $name, string $localPath): void;

    public function delete(string $name): void;
}
