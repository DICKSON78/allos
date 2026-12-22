<?php

namespace App\Mail;

use App\Models\Client;
use App\Models\Setting;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class StatementMail extends Mailable
{
    /** @var array<string, string|null> */
    public array $company;

    public function __construct(public Client $client, public string $balance, public ?string $note, private string $pdf)
    {
        $this->company = Setting::company();
    }

    public function envelope(): Envelope
    {
        return new Envelope(replyTo: [new Address($this->company['email'], $this->company['name'])], subject: "Statement of account from {$this->company['name']}");
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.statement');
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        return [Attachment::fromData(fn () => $this->pdf, 'statement.pdf')->withMime('application/pdf')];
    }
}
