<?php

namespace App\Notifications;

use App\Models\PushSubscription;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OfficeNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $title,
        public string $body,
        public string $url,
        public bool $mail = false,
    ) {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        $devices = $notifiable instanceof User && ! $notifiable->isQuiet() && PushSubscription::where('user_id', $notifiable->id)->exists();

        return ['database', 'broadcast', ...($devices ? [PushChannel::class] : []), ...($this->mail ? ['mail'] : [])];
    }

    /** @return array<string, string> */
    public function toArray(object $notifiable): array
    {
        return ['title' => $this->title, 'body' => $this->body, 'url' => $this->url];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        // With "do not disturb" on, the bell still counts it but nothing pops up.
        return new BroadcastMessage([...$this->toArray($notifiable), 'quiet' => $notifiable instanceof User && $notifiable->isQuiet()]);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject($this->title)->line($this->body)->action('Open Allos Office', url($this->url));
    }
}
