<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class InvitationNotification extends Notification
{
    public function __construct(private string $url, private string $inviter) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('Join Allos Office')
            ->line("{$this->inviter} invited you to Allos Office.")
            ->action('Create your account', $this->url)
            ->line('The link works for 7 days.');
    }
}
