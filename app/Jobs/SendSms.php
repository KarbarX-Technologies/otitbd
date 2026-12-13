<?php

namespace App\Jobs;

use App\Models\SmsMessage;
use App\Support\SmsSender;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Sends one recorded SMS through the gateway; tries three times if the gateway errors. */
class SendSms implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 10;

    public function __construct(public int $smsMessageId, public string $message) {}

    public function handle(): void
    {
        $sms = SmsMessage::query()->find($this->smsMessageId);

        if ($sms !== null && $sms->status === 'queued') {
            SmsSender::deliver($sms, $this->message);
        }
    }

    public function failed(Throwable $error): void
    {
        $sms = SmsMessage::query()->find($this->smsMessageId);

        if ($sms !== null) {
            SmsSender::failed($sms, $error);
        }
    }
}
