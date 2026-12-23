<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells an old owner that an admin gave their page to someone else. Names nobody. */
class PageMoved extends Notification implements ShouldQueue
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
            ->subject(__('family.mail_moved_subject'))
            ->greeting(__('auth.mail_greeting'))
            ->line(__('family.mail_moved_line'))
            ->action(__('family.mail_waiting_button'), route('my.memorials'))
            ->salutation(__('auth.mail_salutation'));
    }
}
