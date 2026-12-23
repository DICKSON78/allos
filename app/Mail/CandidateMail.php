<?php

namespace App\Mail;

use App\Models\Setting;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Any message to somebody outside the office: candidates and suppliers. */
class CandidateMail extends Mailable
{
    use Queueable;

    /** @var array<string, string|null> */
    public array $company;

    public function __construct(public string $title, public string $text, public ?string $button = null, public ?string $link = null, private ?string $pdf = null, private string $file = 'document.pdf')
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
        return $this->pdf === null ? [] : [Attachment::fromData(fn () => $this->pdf, $this->file)->withMime('application/pdf')];
    }
}
