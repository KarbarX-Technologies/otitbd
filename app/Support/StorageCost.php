<?php

namespace App\Support;

use App\Enums\MediaStatus;
use App\Models\Media;
use App\Models\PersonPhoto;
use Throwable;

/**
 * What R2 storage costs, for the public ledger. R2 bills the whole account: the photos and
 * videos (sizes kept on each media row) and the database backups (listed from the backup
 * bucket), with the first GBs free each month. Files on our own server cost nothing extra:
 * the server's bill covers them.
 */
class StorageCost
{
    /** R2 counts in decimal gigabytes. */
    public const GB = 1_000_000_000;

    public const DEFAULT_FREE_GB = 10;

    public static function ratePaisa(): int
    {
        return (int) Settings::get('storage.rate_paisa_per_gb', '0');
    }

    public static function freeGb(): int
    {
        return (int) Settings::get('storage.free_gb', (string) self::DEFAULT_FREE_GB);
    }

    public static function mediaBytes(): int
    {
        $bytes = 0;
        foreach ([Media::query(), PersonPhoto::query()] as $files) {
            $bytes += (int) $files->where('disk', MediaStore::R2)->where('status', MediaStatus::Ready)->sum('size_bytes');
        }

        return $bytes;
    }

    /** The backups kept in R2; null when they cannot be listed right now. */
    public static function backupBytes(): ?int
    {
        $disk = R2::backups();
        if ($disk === null) {
            return 0;
        }

        try {
            return (int) array_sum(array_map($disk->size(...), $disk->allFiles()));
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /** A month's cost of this many bytes: the GBs past the free ones, at the rate, rounded up. */
    public static function paisaFor(int $bytes): int
    {
        $billable = max(0, $bytes - self::freeGb() * self::GB);

        // Whole numbers only (money is never a float): round up by integer division.
        return intdiv($billable * self::ratePaisa() + self::GB - 1, self::GB);
    }

    /** "12.4" (GB, one decimal) in Western digits; localise with Numerals. */
    public static function gb(int $bytes): string
    {
        return number_format($bytes / self::GB, 1);
    }
}
