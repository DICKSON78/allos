<?php

namespace App\Mail;

use App\Models\Setting;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** To somebody from outside who comes to a meeting, with a file for their own calendar. */
class GuestMail extends Mailable
{
    use Queueable;

    /** @var array<string, string|null> */
    public array $company;

    public ?string $button = null;

    public ?string $link = null;

    public function __construct(public string $title, public string $text, public ?string $ics = null)
    {
        $this->company = Setting::company();
    }

    public function envelope(): Envelope
    {
        return new Envelope(replyTo: [new Address($this->company['email'], $this->company['name'])], subject: $this->title);
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.candidate');
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        return $this->ics === null ? [] : [Attachment::fromData(fn () => $this->ics, 'meeting.ics')->withMime('text/calendar')];
    }
}
