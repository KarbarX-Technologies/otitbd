<?php

namespace App\Support;

use App\Jobs\RenameMemorialMedia;
use App\Models\Memorial;

/**
 * The বরেণ্য switch on the admin panel. Off (the default) means the notable pages are not
 * public at all: no section, no page, not in search.
 */
class NotableSection
{
    private const KEY = 'notable.enabled';

    public static function enabled(): bool
    {
        return Settings::get(self::KEY) === '1';
    }

    /** Turning it off renames the pages' files, as for any page leaving public view. */
    public static function setEnabled(bool $enabled): void
    {
        $wasEnabled = self::enabled();
        Settings::set(self::KEY, $enabled ? '1' : '0');

        if ($wasEnabled && ! $enabled) {
            Memorial::query()->whereNotNull('notable_field')->whereHas('media')->pluck('id')
                ->each(fn (int $id) => RenameMemorialMedia::dispatch($id));
        }
    }
}
