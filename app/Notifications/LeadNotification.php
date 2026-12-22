<?php

namespace App\Notifications;

use App\Models\Lead;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class LeadNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private Lead $lead) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $lead = $this->lead;

        return (new MailMessage)->subject('New website enquiry')->replyTo($lead->email, $lead->name)
            ->line("From: {$lead->name}, {$lead->email}")
            ->line('Phone: '.($lead->phone ?: '-'))->line('Organization: '.($lead->organization ?: '-'))->line('Service: '.($lead->service ?: '-'))
            ->line($lead->message)->action('Open leads', url('/office/leads'));
    }
}
