<?php

namespace App\Support;

/**
 * Bangladesh mobile numbers. Stored as E.164 (+8801XXXXXXXXX), shown as 01XXXXXXXXX.
 */
class Phone
{
    /**
     * Read a number typed in any common form (01…, +880…, 880…, 00880…, 1…, Bengali digits,
     * spaces or dashes). Null when it is not a Bangladesh mobile number.
     */
    public static function toE164(string $typed): ?string
    {
        $digits = preg_replace('/[\s\-().]/u', '', Numerals::toWestern($typed)) ?? '';

        if (preg_match('/^(?:\+?880|00880|0)?(1[3-9]\d{8})$/', $digits, $match) !== 1) {
            return null;
        }

        return '+880'.$match[1];
    }

    /** The address that opens a WhatsApp chat with this number. */
    public static function whatsApp(string $e164): string
    {
        return 'https://wa.me/'.ltrim($e164, '+');
    }

    public static function local(string $e164): string
    {
        return '0'.substr($e164, 4);
    }
}
