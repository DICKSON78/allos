<?php

namespace App\Mail;

use App\Models\Quotation;
use App\Models\Setting;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class QuotationMail extends Mailable
{
    /** @var array<string, string|null> */
    public array $company;

    public function __construct(public Quotation $quotation, public ?string $note, private string $pdf)
    {
        $this->company = Setting::company();
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            replyTo: [new Address($this->company['email'], $this->company['name'])],
            subject: "Quotation {$this->quotation->number} from {$this->company['name']}",
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.quotation');
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        return [Attachment::fromData(fn () => $this->pdf, "{$this->quotation->number}.pdf")->withMime('application/pdf')];
    }
}
