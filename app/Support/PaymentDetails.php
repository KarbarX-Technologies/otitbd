<?php

namespace App\Support;

/**
 * Where to send a gift, as an admin sets it on the admin panel: the bKash number and its kind
 * (personal, agent or merchant decides how the giver pays in the app), and the bank details
 * as free text. A part left empty is not shown.
 */
class PaymentDetails
{
    public const BKASH_TYPES = ['personal', 'agent', 'merchant'];

    /** The bKash number in E.164, or null when none is set. */
    public static function bkashNumber(): ?string
    {
        $number = Settings::get('payment.bkash_number');

        return filled($number) ? $number : null;
    }

    public static function bkashType(): string
    {
        $type = Settings::get('payment.bkash_type', 'personal');

        return in_array($type, self::BKASH_TYPES, true) ? $type : 'personal';
    }

    public static function bankDetails(): ?string
    {
        $details = Settings::get('payment.bank_details');

        return filled($details) ? $details : null;
    }

    public static function save(?string $bkashNumber, string $bkashType, ?string $bankDetails): void
    {
        Settings::set('payment.bkash_number', $bkashNumber ?? '');
        Settings::set('payment.bkash_type', $bkashType);
        Settings::set('payment.bank_details', $bankDetails ?? '');
    }
}
