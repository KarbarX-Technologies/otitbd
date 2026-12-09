<?php

namespace App\Support;

use App\Models\SmsMessage;
use Illuminate\Support\Facades\Log;

/**
 * Sends SMS. Only the "log" driver exists for now: it writes the message to the app log,
 * so it works on a developer's machine and is refused on the live site until a real
 * SMS gateway is chosen and added. Every message is recorded with its cost.
 */
class SmsSender
{
    public static function available(): bool
    {
        return config('services.sms.driver') === 'log' && ! app()->isProduction();
    }

    public static function send(string $phoneE164, string $message, string $event): void
    {
        Log::info("SMS (log driver) to {$phoneE164}: {$message}");

        SmsMessage::query()->create([
            'phone' => $phoneE164,
            'event' => $event,
            'status' => 'logged',
            'cost_paisa' => 0,
        ]);
    }
}
