<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Someone tried to register an address that already has an account: tell its owner, nobody else. */
class AlreadyRegistered extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('auth.mail_exists_subject'))
            ->greeting(__('auth.mail_greeting'))
            ->line(__('auth.mail_exists_line'))
            ->action(__('auth.mail_exists_button'), route('login.password'))
            ->line(__('auth.mail_not_you'))
            ->salutation(__('auth.mail_salutation'));
    }
}
