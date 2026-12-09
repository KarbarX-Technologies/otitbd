<?php

namespace App\Support;

/**
 * Shows numbers in the reader's script: Bengali digits (০–৯) for Bangla.
 */
class Numerals
{
    private const WESTERN = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];

    private const BENGALI = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];

    /** Bengali digits back to 0–9, for reading what people type. */
    public static function toWestern(string $value): string
    {
        return str_replace(self::BENGALI, self::WESTERN, $value);
    }

    public static function localize(string|int $value, string $locale): string
    {
        $value = (string) $value;

        return $locale === 'bn' ? str_replace(self::WESTERN, self::BENGALI, $value) : $value;
    }
}
