<?php

namespace App\Support\Backup;

use Carbon\CarbonImmutable;

/**
 * When a scheduled backup is due. Slots are counted from a fixed anchor (a Saturday at the
 * chosen start hour, Dhaka time), so "every 6 hours from 02:00" means 02:00, 08:00, 14:00
 * and 20:00, and "weekly" means every Saturday at the start hour. A slot is due once: when
 * the last scheduled run started before the current slot began.
 */
final class BackupSchedule
{
    /** Hours between backups: 6, 12, a day or a week. */
    public const FREQUENCIES = [6, 12, 24, 168];

    public static function slotStart(CarbonImmutable $now, int $hours, int $startHour): CarbonImmutable
    {
        $hours = in_array($hours, self::FREQUENCIES, true) ? $hours : 24;
        $zone = (string) config('app.display_timezone');
        $anchor = CarbonImmutable::create(2026, 1, 3, max(0, min(23, $startHour)), 0, 0, $zone);
        $span = $hours * 3600;
        $elapsed = $now->getTimestamp() - $anchor->getTimestamp();
        $slots = intdiv($elapsed, $span) - ($elapsed < 0 && $elapsed % $span !== 0 ? 1 : 0);

        return $anchor->addSeconds($slots * $span);
    }

    public static function isDue(CarbonImmutable $now, int $hours, int $startHour, ?CarbonImmutable $lastRun): bool
    {
        return $lastRun === null || $lastRun->lessThan(self::slotStart($now, $hours, $startHour));
    }

    public static function next(CarbonImmutable $now, int $hours, int $startHour): CarbonImmutable
    {
        $hours = in_array($hours, self::FREQUENCIES, true) ? $hours : 24;

        return self::slotStart($now, $hours, $startHour)->addHours($hours);
    }
}
