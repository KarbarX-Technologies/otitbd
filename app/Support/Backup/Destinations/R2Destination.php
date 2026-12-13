<?php

namespace App\Support\Backup\Destinations;

use App\Support\Backup\BackupFile;
use App\Support\R2;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Filesystem\Filesystem;
use RuntimeException;

/** The private R2 backup bucket (never the public media bucket), under database/. */
final class R2Destination implements BackupDestination
{
    private const FOLDER = 'database';

    public function key(): string
    {
        return 'r2';
    }

    public function label(): string
    {
        return __('admin.backups.dest.r2');
    }

    public function put(string $localPath, string $name): void
    {
        $stream = fopen($localPath, 'rb');
        if ($stream === false) {
            throw new RuntimeException("Cannot read {$localPath}.");
        }

        try {
            $this->disk()->writeStream(self::FOLDER.'/'.$name, $stream);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    public function list(): array
    {
        $disk = $this->disk();
        $files = [];
        foreach ($disk->files(self::FOLDER) as $path) {
            $name = basename($path);
            if (BackupFile::valid($name)) {
                $files[] = ['name' => $name, 'size' => $disk->size($path), 'time' => CarbonImmutable::createFromTimestamp($disk->lastModified($path))];
            }
        }
        usort($files, fn (array $a, array $b): int => $b['time'] <=> $a['time']);

        return $files;
    }

    public function fetch(string $name, string $localPath): void
    {
        $in = $this->disk()->readStream(self::FOLDER.'/'.$name);
        $out = fopen($localPath, 'wb');
        if ($in === null || $out === false) {
            throw new RuntimeException("Cannot copy {$name} from R2.");
        }

        try {
            stream_copy_to_stream($in, $out);
        } finally {
            fclose($out);
            if (is_resource($in)) {
                fclose($in);
            }
        }
    }

    public function delete(string $name): void
    {
        $this->disk()->delete(self::FOLDER.'/'.$name);
    }

    private function disk(): Filesystem
    {
        return R2::backups() ?? throw new RuntimeException('The R2 connection is not saved (Admin → Integrations).');
    }
}
