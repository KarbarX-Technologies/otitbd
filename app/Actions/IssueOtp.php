<?php

namespace App\Actions;

use App\Models\OtpCode;
use App\Support\SmsSender;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Create a 6-digit sign-in code and send it by SMS.
 *
 * Every SMS costs money and a bot can ask for thousands, so: one code a minute and five
 * an hour per phone, twenty an hour per IP address.
 */
class IssueOtp
{
    public const TTL_MINUTES = 5;

    /**
     * @throws ValidationException when SMS is not available or a limit is reached
     */
    public function handle(string $phoneE164, ?string $ip): OtpCode
    {
        if (! SmsSender::available()) {
            throw ValidationException::withMessages(['phone' => __('auth.otp_unavailable')]);
        }

        $wait = $this->waitSeconds($phoneE164, $ip);
        if ($wait > 0) {
            throw ValidationException::withMessages(['phone' => __('auth.otp_wait', ['seconds' => $wait])]);
        }

        foreach ($this->limits($phoneE164, $ip) as [$key, , $decay]) {
            RateLimiter::hit($key, $decay);
        }

        // A new code replaces any earlier unused one.
        OtpCode::query()->where('phone', $phoneE164)->whereNull('consumed_at')->update(['consumed_at' => now()]);

        $code = (string) random_int(100000, 999999);
        $otp = OtpCode::query()->create([
            'phone' => $phoneE164,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(self::TTL_MINUTES),
            'ip' => $ip,
            // Readable in the admin log only on a developer's machine: on the live site an
            // admin who could read codes could sign in as anyone.
            'code_encrypted' => app()->isLocal() ? Crypt::encryptString($code) : null,
        ]);

        SmsSender::send($phoneE164, $this->message($code), 'otp');

        return $otp;
    }

    /**
     * Seconds until this phone may ask for another code; 0 when it may ask now.
     * The longest of the full limits, so the screen never promises too early.
     */
    public function waitSeconds(string $phoneE164, ?string $ip): int
    {
        $wait = 0;
        foreach ($this->limits($phoneE164, $ip) as [$key, $max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                $wait = max($wait, RateLimiter::availableIn($key));
            }
        }

        return $wait;
    }

    /**
     * @return list<array{string, int, int}> cache key, codes allowed, window in seconds
     */
    private function limits(string $phoneE164, ?string $ip): array
    {
        return [
            ['otp:minute:'.$phoneE164, 1, 60],
            ['otp:hour:'.$phoneE164, 5, 3600],
            ['otp:ip:'.($ip ?? 'unknown'), 20, 3600],
        ];
    }

    /**
     * Plain ASCII keeps it to one SMS segment (Bangla is billed as Unicode, 70 characters a
     * segment). The last line lets Android fill the code in by itself.
     */
    private function message(string $code): string
    {
        $host = (string) (parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'otitbd.com');

        return "OtitBD code: {$code}\nValid ".self::TTL_MINUTES." minutes. Never share it.\n\n@{$host} #{$code}";
    }
}
