<?php

namespace App\Support\Backup;

use Illuminate\Support\Facades\File;

/**
 * The pending request, the running backup and recent history. Kept in a JSON file, not the
 * database: a restore replaces the database, and this record must survive it.
 */
final class BackupState
{
    private const HISTORY = 30;

    private const EMPTY = ['pending' => null, 'running' => null, 'last_scheduled_at' => null, 'history' => []];

    public function __construct(private string $file) {}

    /** @return array{pending: array<string, mixed>|null, running: array<string, mixed>|null, last_scheduled_at: string|null, history: list<array<string, mixed>>} */
    public function read(): array
    {
        $data = File::exists($this->file) ? json_decode((string) File::get($this->file), true) : null;

        return array_merge(self::EMPTY, is_array($data) ? $data : []);
    }

    /**
     * Apply a change under an exclusive lock, so the admin page and the scheduler never
     * overwrite each other.
     *
     * @param  callable(array<string, mixed>): array<string, mixed>  $change
     */
    public function update(callable $change): void
    {
        File::ensureDirectoryExists(dirname($this->file));
        $handle = fopen($this->file, 'c+');
        if ($handle === false) {
            return;
        }

        flock($handle, LOCK_EX);
        try {
            $data = array_merge(self::EMPTY, json_decode(stream_get_contents($handle) ?: '[]', true) ?: []);
            $data = $change($data);
            $data['history'] = array_slice($data['history'], 0, self::HISTORY);
            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, (string) json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            fflush($handle);
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /**
     * Ask for a backup at the next tick. False when one is already pending or running.
     *
     * @param  array<string, mixed>  $request
     */
    public function request(array $request): bool
    {
        $accepted = false;
        $this->update(function (array $data) use ($request, &$accepted): array {
            if ($data['pending'] === null && $data['running'] === null) {
                $data['pending'] = $request + ['requested_at' => now()->toIso8601String()];
                $accepted = true;
            }

            return $data;
        });

        return $accepted;
    }
}
