<?php

namespace App\Notifications;

use App\Models\Memorial;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a page's owner that a visitor's message waits for approval. It never carries the
 * message itself: words nobody has approved stay out of mail servers and logs.
 */
class MessageWaiting extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Memorial $memorial) {}

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $name = $this->memorial->name;

        return (new MailMessage)
            ->subject(__('messages.mail_waiting_subject', ['name' => $name]))
            ->greeting(__('auth.mail_greeting'))
            ->line(__('messages.mail_waiting_line', ['name' => $name]))
            ->action(__('messages.mail_waiting_button'), route('memorials.edit', $this->memorial))
            ->line(__('messages.mail_waiting_once'))
            ->salutation(__('auth.mail_salutation'));
    }
}
