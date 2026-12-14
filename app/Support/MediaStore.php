<?php

namespace App\Support;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

/**
 * Where photos and videos are kept. Once R2 is saved on Admin → ইন্টিগ্রেশন, the browser
 * sends each file straight to the R2 media bucket and the converted files stay there. Until
 * then, and only off the live site, our own disks stand in: uploads on the private disk,
 * converted files on the public disk. Each media row remembers which ("r2" or "local"), so
 * switching later leaves older files where they are.
 */
class MediaStore
{
    public const R2 = 'r2';

    public const LOCAL = 'local';

    /** Where a new upload goes, or null when uploads are not offered (live site without R2). */
    public static function current(): ?string
    {
        if (R2::media() !== null) {
            return self::R2;
        }

        return app()->isProduction() ? null : self::LOCAL;
    }

    /** Where the browser's file lands before it is converted. */
    public static function uploads(string $store): Filesystem
    {
        return $store === self::R2 ? self::r2() : Storage::disk('local');
    }

    /** Where the converted files are kept and served from. */
    public static function files(string $store): Filesystem
    {
        return $store === self::R2 ? self::r2() : Storage::disk('public');
    }

    private static function r2(): Filesystem
    {
        return R2::media() ?? throw new \RuntimeException('R2 is not set up.');
    }
}
