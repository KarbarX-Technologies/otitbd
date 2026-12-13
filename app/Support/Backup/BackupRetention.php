<?php

namespace App\Support\Backup;

use Carbon\CarbonImmutable;

/**
 * Which backup files to delete. A file goes once it is older than the days to keep, but the
 * newest few always stay: if backups start failing, the last good ones must not age out.
 * Safety copies (taken before a restore) follow the same rule in their own group.
 */
final class BackupRetention
{
    public const MIN_KEEP = 3;

    /**
     * @param  list<array{name: string, size: int, time: CarbonImmutable}>  $files
     * @return list<string> names to delete
     */
    public static function toDelete(array $files, int $keepDays, CarbonImmutable $now, int $minKeep = self::MIN_KEEP): array
    {
        if ($keepDays <= 0) {
            return [];
        }

        $cutoff = $now->subDays($keepDays);
        $delete = [];
        foreach ([false, true] as $safety) {
            $group = array_values(array_filter($files, fn (array $file): bool => BackupFile::isSafety($file['name']) === $safety));
            usort($group, fn (array $a, array $b): int => $b['time'] <=> $a['time']);
            foreach (array_slice($group, $minKeep) as $file) {
                if ($file['time']->lessThan($cutoff)) {
                    $delete[] = $file['name'];
                }
            }
        }

        return $delete;
    }
}
