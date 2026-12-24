<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Something from the family waits for the owner. No names and nothing of what was added. */
class FamilyWaiting extends Notification implements ShouldQueue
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
            ->subject(__('family.mail_waiting_subject'))
            ->greeting(__('auth.mail_greeting'))
            ->line(__('family.mail_waiting_line'))
            ->action(__('family.mail_waiting_button'), route('my.memorials'))
            ->line(__('family.mail_waiting_once'))
            ->salutation(__('auth.mail_salutation'));
    }
}
