<?php

namespace App\Notifications;

use App\Models\User;
use App\Support\Numerals;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

/** The link that proves an email address belongs to the person who registered it. */
class VerifyEmail extends Notification implements ShouldQueue
{
    use Queueable;

    public const TTL_MINUTES = 60;

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        // The hash ties the link to this address: after the email changes, an old link fails.
        $url = URL::temporarySignedRoute('email.verify', now()->addMinutes(self::TTL_MINUTES), [
            'user' => $notifiable->id,
            'hash' => sha1((string) $notifiable->email),
        ]);

        return (new MailMessage)
            ->subject(__('auth.mail_verify_subject'))
            ->greeting(__('auth.mail_greeting'))
            ->line(__('auth.mail_verify_line'))
            ->action(__('auth.mail_verify_button'), $url)
            ->line(Numerals::localize(__('auth.mail_verify_expires', ['minutes' => self::TTL_MINUTES]), app()->getLocale()))
            ->line(__('auth.mail_not_you'))
            ->salutation(__('auth.mail_salutation'));
    }
}
