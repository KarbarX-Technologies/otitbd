<?php

namespace App\Support;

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

    public static function setEnabled(bool $enabled): void
    {
        Settings::set(self::KEY, $enabled ? '1' : '0');
    }
}
