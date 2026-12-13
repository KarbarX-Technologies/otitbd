<?php

namespace App\Support\Backup\Destinations;

use App\Support\Backup\BackupFile;
use App\Support\Backup\Dropbox;
use Carbon\CarbonImmutable;

/** A folder in the connected Dropbox account. */
final class DropboxDestination implements BackupDestination
{
    public function __construct(private Dropbox $dropbox, private string $folder) {}

    public function key(): string
    {
        return 'dropbox';
    }

    public function label(): string
    {
        return __('admin.backups.dest.dropbox');
    }

    public function put(string $localPath, string $name): void
    {
        $this->dropbox->upload($localPath, $this->path($name));
    }

    public function list(): array
    {
        $files = [];
        foreach ($this->dropbox->listFolder($this->folder) as $entry) {
            if (($entry['.tag'] ?? '') === 'file' && BackupFile::valid((string) $entry['name'])) {
                $files[] = ['name' => (string) $entry['name'], 'size' => (int) $entry['size'], 'time' => CarbonImmutable::parse((string) $entry['server_modified'])];
            }
        }
        usort($files, fn (array $a, array $b): int => $b['time'] <=> $a['time']);

        return $files;
    }

    public function fetch(string $name, string $localPath): void
    {
        $this->dropbox->download($this->path($name), $localPath);
    }

    public function delete(string $name): void
    {
        $this->dropbox->delete($this->path($name));
    }

    private function path(string $name): string
    {
        return rtrim($this->folder, '/').'/'.$name;
    }
}
