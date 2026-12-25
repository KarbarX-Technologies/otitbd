<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A relative asks how the two are related. Not who: that is only on the page, after signing in. */
class RelativeAsks extends Notification implements ShouldQueue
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
            ->subject(__('find.mail_subject'))
            ->greeting(__('auth.mail_greeting'))
            ->line(__('find.mail_line'))
            ->action(__('find.mail_button'), route('my.memorials'))
            ->line(__('find.mail_off'))
            ->salutation(__('auth.mail_salutation'));
    }
}
