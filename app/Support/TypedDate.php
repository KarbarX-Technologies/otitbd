<?php

namespace App\Support;

use App\Enums\DatePrecision;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * A date as a person types it: a precision (day, year or about) and a value in either digits.
 */
class TypedDate
{
    /**
     * A full date for "day", a year for "year" and "about" (kept as 1 January); null with no
     * precision. A bad value fails validation on $field.
     */
    public static function parse(string $precision, string $typed, string $field): ?string
    {
        $value = trim(Numerals::toWestern($typed));

        if ($precision === '') {
            return null;
        }
        if ($value === '') {
            throw ValidationException::withMessages([$field => __('admin.memorial.date_missing')]);
        }

        if ($precision === DatePrecision::Day->value) {
            $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? Carbon::createFromFormat('!Y-m-d', $value) : null;
            if (! $date instanceof Carbon || $date->format('Y-m-d') !== $value || $date->year < 1800 || $date->isFuture()) {
                throw ValidationException::withMessages([$field => __('admin.memorial.date_invalid')]);
            }

            return $value;
        }

        if (preg_match('/^\d{4}$/', $value) !== 1 || (int) $value < 1800 || (int) $value > now()->year) {
            throw ValidationException::withMessages([$field => __('admin.memorial.year_invalid')]);
        }

        return $value.'-01-01';
    }
}
