<?php

namespace App\Mail;

use App\Models\Setting;
use App\Models\Ticket;
use App\Models\TicketMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

/** To the client of a ticket. The Message-ID holds the token, so an answer finds its way back. */
class TicketMail extends Mailable
{
    use Queueable;

    /** Everything under this line in an answer is the old conversation. */
    public const LINE = '--- Write your answer above this line ---';

    /** @var array<string, string|null> */
    public array $company;

    public bool $inbox;

    public function __construct(public Ticket $ticket, public ?TicketMessage $message = null)
    {
        $this->company = Setting::company();
        $this->inbox = Setting::support()['mailbox_on'] === '1';
    }

    public function envelope(): Envelope
    {
        $support = Setting::support()['support_email'];

        return new Envelope(replyTo: [new Address($this->inbox && $support ? $support : $this->company['email'], $this->company['name'])], subject: ($this->message ? 'Re: ' : '')."{$this->ticket->subject} [{$this->ticket->number}]");
    }

    public function headers(): Headers
    {
        $last = $this->ticket->messages()->where('from_client', true)->whereNotNull('message_id')->latest('id')->value('message_id');
        $host = parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost';

        return new Headers(
            messageId: "ticket.{$this->ticket->token}.".($this->message?->id ?? 0)."@{$host}",
            references: $last && ! str_starts_with($last, 'sha1:') ? [$last] : [],
            // Nobody has to answer the note of arrival, least of all another robot.
            text: $this->message ? [] : ['Auto-Submitted' => 'auto-replied', 'X-Auto-Response-Suppress' => 'All'],
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.ticket');
    }

    /** @return list<Attachment> files up to 10 MB in all; larger ones wait on the page */
    public function attachments(): array
    {
        $files = $this->message?->attachments ?? collect();

        return $files->sum('size') > 10 * 1024 * 1024 ? [] : $files->map(fn ($f) => Attachment::fromStorageDisk('local', $f->path)->as($f->name)->withMime($f->mime ?: 'application/octet-stream'))->values()->all();
    }
}
