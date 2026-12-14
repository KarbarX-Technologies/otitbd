<?php

namespace App\Actions;

use App\Models\User;
use App\Notifications\AlreadyRegistered;
use App\Notifications\VerifyEmail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Email the confirmation link to an unconfirmed address, or tell the owner of a confirmed one
 * that someone tried to register it. An unknown address gets nothing, and the screen says the
 * same in every case, so the form never shows which emails have accounts.
 *
 * Each email is a chance for spam: one a minute and five an hour per address, twenty an hour
 * per IP address.
 */
class SendEmailLink
{
    /**
     * @throws ValidationException when a limit is reached
     */
    public function handle(string $email, ?string $ip): void
    {
        $this->throttle($email, $ip);

        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            return;
        }

        $notification = $user->email_verified_at === null ? new VerifyEmail : new AlreadyRegistered;
        $user->notify($notification->locale(app()->getLocale()));
    }

    /**
     * Count one email to this address, or refuse when a limit is reached. Every email the
     * site sends to an address someone typed goes through here.
     *
     * @throws ValidationException when a limit is reached
     */
    public function throttle(string $email, ?string $ip): void
    {
        $wait = $this->waitSeconds($email, $ip);
        if ($wait > 0) {
            throw ValidationException::withMessages(['email' => __('auth.email_wait', ['seconds' => $wait])]);
        }

        foreach ($this->limits($email, $ip) as [$key, , $decay]) {
            RateLimiter::hit($key, $decay);
        }
    }

    /** Seconds until this address may get another email; 0 when it may now. */
    public function waitSeconds(string $email, ?string $ip): int
    {
        $wait = 0;
        foreach ($this->limits($email, $ip) as [$key, $max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                $wait = max($wait, RateLimiter::availableIn($key));
            }
        }

        return $wait;
    }

    /** Lower-case and trimmed, so one address is one account however it is typed. */
    public static function normalize(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    /**
     * @return list<array{string, int, int}> cache key, emails allowed, window in seconds
     */
    private function limits(string $email, ?string $ip): array
    {
        return [
            ['email-link:minute:'.$email, 1, 60],
            ['email-link:hour:'.$email, 5, 3600],
            ['email-link:ip:'.($ip ?? 'unknown'), 20, 3600],
        ];
    }
}
