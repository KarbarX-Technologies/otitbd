<?php

namespace App\Support\Backup;

use Carbon\CarbonImmutable;

/**
 * Names of database backup files. Every listing, delete and restore goes through valid(),
 * so a typed name can never point outside the backup folder or at a file this did not write.
 */
final class BackupFile
{
    public const PREFIX = 'otitbd-db-';

    /** Taken just before a restore; kept on the server only. */
    public const SAFETY_PREFIX = 'pre-restore-';

    private const PATTERN = '/\A(otitbd-db|pre-restore)-\d{4}-\d{2}-\d{2}_\d{6}\.dump\z/';

    public static function make(CarbonImmutable $at, string $prefix = self::PREFIX): string
    {
        return $prefix.$at->setTimezone((string) config('app.display_timezone'))->format('Y-m-d_His').'.dump';
    }

    public static function valid(string $name): bool
    {
        return (bool) preg_match(self::PATTERN, $name);
    }

    public static function isSafety(string $name): bool
    {
        return str_starts_with($name, self::SAFETY_PREFIX);
    }
}
