<?php

namespace App\Notifications;

use App\Models\User;
use App\Support\Numerals;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The one-time link to choose a new password, sent to the account's email. */
class ResetPasswordLink extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $token) {}

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $url = route('password.reset', ['token' => $this->token, 'email' => $notifiable->email]);
        $minutes = (int) config('auth.passwords.users.expire');

        return (new MailMessage)
            ->subject(__('auth.mail_reset_subject'))
            ->greeting(__('auth.mail_greeting'))
            ->line(__('auth.mail_reset_line'))
            ->action(__('auth.mail_reset_button'), $url)
            ->line(Numerals::localize(__('auth.mail_verify_expires', ['minutes' => $minutes]), app()->getLocale()))
            ->line(__('auth.mail_not_you'))
            ->salutation(__('auth.mail_salutation'));
    }
}
