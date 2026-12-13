<?php

namespace App\Support\Backup\Destinations;

use App\Support\Backup\BackupFile;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;

/** The server's own disk (storage/app/backups), where every backup is made first. */
final class LocalDestination implements BackupDestination
{
    public function __construct(private string $dir) {}

    public function key(): string
    {
        return 'local';
    }

    public function label(): string
    {
        return __('admin.backups.dest.local');
    }

    public function path(string $name): string
    {
        return $this->dir.'/'.$name;
    }

    public function put(string $localPath, string $name): void
    {
        if (realpath($localPath) !== realpath($this->path($name))) {
            File::copy($localPath, $this->path($name));
        }
    }

    public function list(): array
    {
        if (! File::isDirectory($this->dir)) {
            return [];
        }

        $files = [];
        foreach (File::files($this->dir) as $file) {
            if (BackupFile::valid($file->getFilename())) {
                $files[] = ['name' => $file->getFilename(), 'size' => (int) $file->getSize(), 'time' => CarbonImmutable::createFromTimestamp($file->getMTime())];
            }
        }
        usort($files, fn (array $a, array $b): int => $b['time'] <=> $a['time']);

        return $files;
    }

    public function fetch(string $name, string $localPath): void
    {
        File::copy($this->path($name), $localPath);
    }

    public function delete(string $name): void
    {
        File::delete($this->path($name));
    }
}
