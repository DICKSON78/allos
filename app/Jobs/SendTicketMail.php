<?php

namespace App\Jobs;

use App\Mail\TicketMail;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use App\Notifications\OfficeNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Throwable;

/** An answer to the client, or without a message the note that the request has arrived. */
class SendTicketMail implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(public int $ticketId, public ?int $messageId = null) {}

    public function handle(): void
    {
        $ticket = Ticket::find($this->ticketId);
        $message = $this->messageId ? TicketMessage::with('attachments', 'user:id,name')->find($this->messageId) : null;

        if (! $ticket?->email || ($this->messageId && (! $message || $message->emailed_at))) {
            return;
        }

        Mail::to($ticket->email, $ticket->name)->send(new TicketMail($ticket, $message));
        $message?->update(['emailed_at' => now()]);
    }

    public function failed(?Throwable $e): void
    {
        if ($ticket = Ticket::find($this->ticketId)) {
            $ticket->record("an email to {$ticket->email} could not be sent");
            Notification::send(User::active()->whereKey($ticket->assignee_id)->get(), new OfficeNotification('An email to a client could not be sent', "{$ticket->number}, {$ticket->email}. Send the link in another way.", $ticket->url()));
        }
    }
}
