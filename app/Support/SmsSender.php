<?php

namespace App\Support;

use App\Jobs\SendSms;
use App\Models\SmsMessage;
use Illuminate\Support\Facades\Log;
use Throwable;
use Xenon\LaravelBDSms\Facades\SMS;
use Xenon\LaravelBDSms\Sender;

/**
 * Sends SMS through the gateway an admin chose on the admin panel (ইন্টিগ্রেশন), with the
 * credentials saved there (encrypted). The "log" gateway writes the message to the app log
 * instead, and is refused on the live site. Every message is recorded; the cost per SMS
 * set on the admin panel is counted only when the gateway accepted it. Sending happens on
 * the queue, so a slow gateway never holds up the page.
 */
class SmsSender
{
    /** Bangladeshi gateways from xenon/laravelbdsms, plus the log gateway. */
    public const PROVIDERS = ['log', 'BulkSmsBD', 'BDBulkSms', 'MimSms', 'GreenWeb', 'Alpha', 'Esms', 'BoomCast', 'Metronet', 'Mobireach'];

    /** Messages that still count against the daily cap. */
    private const COUNTED = ['queued', 'sent', 'logged'];

    public static function provider(): string
    {
        $provider = (string) Settings::get('sms.provider', 'log');

        return in_array($provider, self::PROVIDERS, true) ? $provider : 'log';
    }

    /**
     * The saved gateway credentials, or [] when there are none.
     *
     * @return array<string, mixed>
     */
    public static function credentials(): array
    {
        $decoded = json_decode((string) Settings::secret('sms.credentials'), true);

        return is_array($decoded) ? $decoded : [];
    }

    public static function costPaisa(): int
    {
        return max(0, Settings::int('sms.cost_paisa'));
    }

    /** Can an SMS go out now: a usable gateway, and room under the daily cap. */
    public static function available(): bool
    {
        $ready = self::provider() === 'log' ? ! app()->isProduction() : self::credentials() !== [];

        return $ready && ! self::capReached();
    }

    public static function send(string $phoneE164, string $message, string $event): void
    {
        $sms = SmsMessage::query()->create([
            'phone' => $phoneE164,
            'event' => $event,
            'status' => 'queued',
            'cost_paisa' => 0,
        ]);

        SendSms::dispatch($sms->id, $message);
    }

    /** The gateway call, run by the SendSms job. A thrown error lets the job try again. */
    public static function deliver(SmsMessage $sms, string $message): void
    {
        $provider = self::provider();

        if ($provider === 'log') {
            if (app()->isProduction()) {
                $sms->update(['status' => 'failed', 'error' => 'The log gateway is not allowed on the live site.']);

                return;
            }

            Log::info("SMS (log gateway) to {$sms->phone}: {$message}");
            $sms->update(['status' => 'logged']);

            return;
        }

        $credentials = self::credentials();
        if ($credentials === [] || $sms->phone === null) {
            $sms->update(['status' => 'failed', 'error' => 'No gateway credentials saved.']);

            return;
        }

        // No leading backslash: the library recognises the provider class only in this form.
        $class = 'Xenon\\LaravelBDSms\\Provider\\'.$provider;
        config(['sms.providers.'.$class => $credentials]);

        SMS::via($class)->shoot('0'.substr($sms->phone, 4), $message);

        if (Sender::getInstance()->getAcceptance() === false) {
            $sms->update(['status' => 'failed', 'error' => 'The gateway refused the message.']);

            return;
        }

        $sms->update(['status' => 'sent', 'cost_paisa' => self::costPaisa(), 'error' => null]);
    }

    public static function failed(SmsMessage $sms, Throwable $error): void
    {
        $sms->update(['status' => 'failed', 'error' => mb_substr($error->getMessage(), 0, 300)]);
    }

    private static function capReached(): bool
    {
        $cap = Settings::int('sms.daily_cap');
        if ($cap <= 0) {
            return false;
        }

        return SmsMessage::query()
            ->whereIn('status', self::COUNTED)
            ->where('created_at', '>=', now(config('app.display_timezone'))->startOfDay()->utc())
            ->count() >= $cap;
    }
}
