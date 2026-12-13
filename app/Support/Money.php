<?php

namespace App\Support;

/**
 * Money is kept as whole paisa (100 paisa = 1 taka), never as a float.
 */
class Money
{
    /** "1,200.50" style taka from paisa, in Western digits (localise with Numerals). */
    public static function taka(int $paisa): string
    {
        $sign = $paisa < 0 ? '-' : '';
        $paisa = abs($paisa);

        return $sign.number_format(intdiv($paisa, 100)).'.'.str_pad((string) ($paisa % 100), 2, '0', STR_PAD_LEFT);
    }

    /**
     * Paisa from what a person typed in taka ("1200", "১২০০.৫", "1,200.50"); null if it is
     * not a plain amount with at most two decimals. Read as text, so no float rounding.
     */
    public static function toPaisa(string $taka): ?int
    {
        $taka = str_replace([',', ' '], '', Numerals::toWestern(trim($taka)));

        if (preg_match('/^(\d{1,12})(?:\.(\d{1,2}))?$/', $taka, $parts) !== 1) {
            return null;
        }

        return (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '0', 2, '0');
    }
}
