<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class PendingEmailConfirmation extends Notification
{
    public function __construct(private string $url) {}

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Confirm your new email address'))
            ->line(__('Your current email remains active until you confirm this change.'))
            ->action(__('Confirm email change'), $this->url)
            ->line(__('Verification link expires in 60 minutes.'))
            ->line(__('If you did not request this change, ignore this email.'));
    }
}
