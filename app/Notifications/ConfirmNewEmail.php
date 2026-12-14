<?php

namespace App\Notifications;

use App\Support\Numerals;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent to an address a signed-in person wants on their account. The link carries the address
 * itself, so nothing is saved until whoever reads that inbox clicks it.
 */
class ConfirmNewEmail extends Notification implements ShouldQueue
{
    use Queueable;

    public const TTL_MINUTES = 60;

    public function __construct(public string $url) {}

    /**
     * @return list<string>
     */
    public function via(AnonymousNotifiable $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(AnonymousNotifiable $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('account.mail_email_subject'))
            ->greeting(__('auth.mail_greeting'))
            ->line(__('account.mail_email_line'))
            ->action(__('auth.mail_verify_button'), $this->url)
            ->line(Numerals::localize(__('auth.mail_verify_expires', ['minutes' => self::TTL_MINUTES]), app()->getLocale()))
            ->line(__('auth.mail_not_you'))
            ->salutation(__('auth.mail_salutation'));
    }
}
