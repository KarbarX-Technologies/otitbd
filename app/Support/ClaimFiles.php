<?php

namespace App\Support;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

/**
 * Where papers sent with a death claim (and receipts sent with a gift, under `receipts/`) are
 * kept: the private R2 backup bucket, under `claims/`, never the public media bucket. Off the live site without R2, the server's
 * private disk stands in. Each file row remembers which.
 */
class ClaimFiles
{
    public const R2 = 'r2';

    public const LOCAL = 'local';

    public const FOLDER = 'claims';

    /** What may be sent: photos and PDF. */
    public const TYPES = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];

    public const MAX_BYTES = 10 * 1024 * 1024;

    public const MAX_FILES = 5;

    /** How long an upload address, or an admin's link to a file, works. */
    public const LINK_MINUTES = 10;

    /** Days a decided claim keeps its files. */
    public const KEEP_DAYS = 30;

    /** Where a new file goes, or null when files cannot be taken (live site without R2). */
    public static function current(): ?string
    {
        if (R2::backups() !== null) {
            return self::R2;
        }

        return app()->isProduction() ? null : self::LOCAL;
    }

    public static function disk(string $store): Filesystem
    {
        return $store === self::R2
            ? (R2::backups() ?? throw new \RuntimeException('R2 is not set up.'))
            : Storage::disk('local');
    }
}
