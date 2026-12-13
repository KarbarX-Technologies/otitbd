<?php

namespace App\Console\Commands;

use App\Models\SmsMessage;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Removes the phone number from SMS records older than 90 days, as the privacy page
 * promises. The record itself stays: its reason and cost feed the public cost ledger.
 */
#[Signature('otitbd:forget-sms-phones')]
#[Description('Remove phone numbers from SMS records older than 90 days')]
class ForgetSmsPhones extends Command
{
    public function handle(): int
    {
        $forgotten = SmsMessage::query()
            ->whereNotNull('phone')
            ->where('created_at', '<', now()->subDays(SmsMessage::KEEP_PHONE_DAYS))
            ->update(['phone' => null]);

        $this->info("Removed the phone number from {$forgotten} SMS records.");

        return self::SUCCESS;
    }
}
