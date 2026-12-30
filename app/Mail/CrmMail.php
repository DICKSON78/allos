<?php

namespace App\Mail;

use App\Models\Attachment as File;
use App\Models\Setting;
use App\Models\User;
use App\Support\MailText;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Support\Collection;

/** An email of somebody in sales, of a sequence, or of a campaign. */
class CrmMail extends Mailable
{
    /** @var array<string, string|null> */
    public array $company;

    public string $written;

    /**
     * @param  string  $text  Markdown with everything filled in
     * @param  string|null  $unsubscribe  for everything that goes out by itself
     * @param  array<string, string>  $links  addresses that go through our own, to count who opened them
     * @param  Collection<int, File>|null  $files
     */
    public function __construct(public string $title, public string $text, public string $id, public ?User $sender = null, public ?string $answers = null, public ?string $unsubscribe = null, public bool $campaign = false, array $links = [], public ?Collection $files = null, public ?string $plain = null)
    {
        $this->company = Setting::company();
        $this->written = preg_replace_callback('/href="(https?:[^"]+)"/', fn ($m) => 'href="'.e($links[html_entity_decode($m[1], ENT_QUOTES)] ?? html_entity_decode($m[1], ENT_QUOTES)).'"', MailText::html($text));
    }

    public function envelope(): Envelope
    {
        $name = $this->sender && ! $this->campaign ? "{$this->sender->name}, {$this->company['name']}" : $this->company['name'];

        return new Envelope(from: new Address((string) config('mail.from.address'), $name), replyTo: [new Address(self::answersTo($this->sender), $name)], subject: $this->title);
    }

    /** A mailbox that is read here, so the answer is seen by everybody in sales. Otherwise the person who wrote. */
    public static function answersTo(?User $sender): string
    {
        $crm = Setting::crm();
        $support = Setting::support();

        return match (true) {
            $crm['sales_mailbox_on'] === '1' && $crm['sales_email'] => $crm['sales_email'],
            $support['mailbox_on'] === '1' && $support['support_email'] => $support['support_email'],
            default => $sender?->email ?? Setting::company()['email'],
        };
    }

    public function headers(): Headers
    {
        $answers = $this->answers && ! str_starts_with($this->answers, 'sha1:') ? $this->answers : null;

        return new Headers(messageId: $this->id, references: $answers ? [$answers] : [], text: [
            ...($answers ? ['In-Reply-To' => "<{$answers}>"] : []),
            ...($this->unsubscribe ? ['List-Unsubscribe' => "<{$this->unsubscribe}>", 'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click'] : []),
            ...($this->campaign ? ['Precedence' => 'bulk'] : []),
        ]);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.crm', text: 'mail.crm-text');
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        return ($this->files ?? collect())->map(fn ($f) => Attachment::fromStorageDisk('local', $f->path)->as($f->name)->withMime($f->mime ?: 'application/octet-stream'))->values()->all();
    }
}
