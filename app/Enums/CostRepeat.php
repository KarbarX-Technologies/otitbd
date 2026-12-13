<?php

namespace App\Enums;

use Illuminate\Support\Carbon;

/** How often a repeating bill comes back. */
enum CostRepeat: string
{
    case Month = 'month';
    case Year = 'year';

    /** The due date after this one. Due days are 1 to 28, so no month is ever skipped. */
    public function after(Carbon $date): Carbon
    {
        return match ($this) {
            self::Month => $date->copy()->addMonthNoOverflow(),
            self::Year => $date->copy()->addYearNoOverflow(),
        };
    }
}
