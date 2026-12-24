<?php

namespace App\Support;

use App\Enums\DatePrecision;
use App\Models\Memorial;
use App\Models\Person;
use Illuminate\Support\Carbon;

/**
 * How old someone is, or was. Exact only when the dates are known to the day; from years alone
 * it can be one off, so it is "about". Nothing without a birth year: it never guesses.
 */
class Age
{
    /** From a year alone, the difference after which someone is surely 18. */
    private const SURELY_ADULT = 19;

    private function __construct(public readonly int $years, public readonly bool $isAbout) {}

    public static function of(Person|Memorial $who): ?self
    {
        $today = Carbon::now('Asia/Dhaka');
        if ($who->birth_year === null || (! $who->is_living && $who->death_year === null)) {
            return null;
        }

        if ($who instanceof Memorial && $who->birth_precision === DatePrecision::Day && ($who->is_living || $who->death_precision === DatePrecision::Day)) {
            $end = $who->is_living ? $today->toDateString() : $who->death_date?->toDateString();
            $years = (int) Carbon::parse((string) $who->birth_date?->toDateString())->diffInYears(Carbon::parse((string) $end));
            $isAbout = false;
        } else {
            $years = ($who->is_living ? $today->year : (int) $who->death_year) - $who->birth_year;
            $isAbout = true;
        }

        return $years < 0 ? null : new self($years, $isAbout);
    }

    /** Surely 18 or older; an unknown age is not. */
    public static function isAdult(Person|Memorial $who): bool
    {
        $age = self::of($who);

        return $age !== null && $age->years >= ($age->isAbout ? self::SURELY_ADULT : 18);
    }

    /** ৩৪, or আনু. ৩৪ */
    public function number(): string
    {
        $years = $this->years === 0 ? __('tree.under_one') : Numerals::localize($this->years, app()->getLocale());

        return $this->isAbout && $this->years > 0 ? __('search.about_year', ['year' => $years]) : $years;
    }

    /** ৩৪ বছর, or আনু. ৩৪ বছর */
    public function text(): string
    {
        return $this->years === 0 ? $this->number() : trans_choice('tree.years', $this->years, ['count' => $this->number()]);
    }
}
