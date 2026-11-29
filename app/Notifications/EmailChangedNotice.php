<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class EmailChangedNotice extends Notification
{
    private string $maskedTarget;

    public function __construct(string $target)
    {
        $this->maskedTarget = mb_substr($target, 0, 1).'***@***';
    }

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Your account email has changed'))
            ->line(__('Your account email was changed to :email after confirmation.', ['email' => $this->maskedTarget]))
            ->line(__('If you did not authorize this change, contact support.'));
    }
}
