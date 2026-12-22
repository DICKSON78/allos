<?php

namespace App\Mail;

use App\Models\Invoice;
use App\Models\Setting;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class InvoiceMail extends Mailable
{
    /** @var array<string, string|null> */
    public array $company;

    public function __construct(public Invoice $invoice, public ?string $note, private string $pdf)
    {
        $this->company = Setting::company();
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            replyTo: [new Address($this->company['email'], $this->company['name'])],
            subject: "Invoice {$this->invoice->number} from {$this->company['name']}",
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.invoice');
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        return [Attachment::fromData(fn () => $this->pdf, "{$this->invoice->number}.pdf")->withMime('application/pdf')];
    }
}
