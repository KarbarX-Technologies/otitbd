<?php

namespace App\Enums;

/** What a page's family is told when its funding runs out: soon, or already. The page itself always stays. */
enum FundingStage: string
{
    /** In the last months of the last funded year. */
    case Short = 'short';

    /** That year is over: the general fund pays. */
    case General = 'general';

    /** The month of the last funded year in which the family is told. */
    public const SHORT_FROM_MONTH = 10;

    /** On the calendar of Bangladesh. Null while there is time, or when no year was ever set. */
    public static function of(?int $fundedUntil): ?self
    {
        $today = now(config('app.display_timezone'));

        return match (true) {
            $fundedUntil === null || $fundedUntil > $today->year => null,
            $fundedUntil < $today->year => self::General,
            $today->month >= self::SHORT_FROM_MONTH => self::Short,
            default => null,
        };
    }
}
