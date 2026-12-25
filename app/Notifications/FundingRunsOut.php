<?php

namespace App\Notifications;

use App\Enums\FundingStage;
use App\Models\Memorial;
use App\Models\User;
use App\Support\Numerals;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells a page's owner that its funding is running short, or that the general fund now pays. */
class FundingRunsOut extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Memorial $memorial, public FundingStage $stage) {}

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $words = ['name' => $this->memorial->name, 'year' => Numerals::localize((string) $this->memorial->funded_until, app()->getLocale())];

        return (new MailMessage)
            ->subject(__('memorial.funding_mail.'.$this->stage->value.'_subject', $words))
            ->greeting(__('auth.mail_greeting'))
            ->line(__('memorial.funding_mail.'.$this->stage->value.'_line', $words))
            ->line(__('memorial.funding_mail.stays'))
            ->action(__('memorial.contribute'), route('contribute', ['m' => $this->memorial]))
            ->salutation(__('auth.mail_salutation'));
    }
}
