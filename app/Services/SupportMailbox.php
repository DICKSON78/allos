<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Notifications\OfficeNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Webklex\PHPIMAP\Message;

/** Reads the mailbox of support and turns every email into a ticket, or into an answer on one. */
class SupportMailbox extends Mailbox
{
    /** New tickets from one address within an hour. What comes on top is kept, but among the spam and without an answer. */
    private const PER_HOUR = 15;

    public function __construct(private TicketService $tickets) {}

    protected function settings(): array
    {
        $s = Setting::support();

        return ['on' => $s['mailbox_on'] === '1', 'host' => $s['imap_host'], 'port' => $s['imap_port'], 'username' => $s['imap_username'], 'password' => Setting::secret('imap_password'), 'folder' => $s['imap_folder'], 'since' => $s['mailbox_since']];
    }

    protected function unreadable(Message $mail): void
    {
        Notification::send($this->tickets->team(), new OfficeNotification('An email to support could not be read', Str::limit("From {$mail->getFrom()->first()?->mail}. Open the mailbox to read it.", 200), '/office/support', mail: true));
    }

    /** Null when the email is no request: a robot, a message that could not be delivered, or one that was taken already. */
    public function take(Message $mail): ?Ticket
    {
        $head = $this->headers((string) $mail->getHeader()?->raw);
        $from = $mail->getFrom()->first();
        $email = Str::lower(trim((string) $from?->mail));
        $thread = $this->thread(($head['in-reply-to'] ?? '').' '.($head['references'] ?? ''));

        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || $this->isRobot($head, $email)) {
            // A failed delivery belongs to the ticket that sent it.
            $failed = $thread ?? (str_starts_with($email, 'mailer-daemon@') || str_starts_with($email, 'postmaster@') ? $this->thread($mail->getTextBody().' '.$mail->getRawBody()) : null);
            $failed?->record("an email to {$failed->email} came back: ".Str::limit(trim(self::decode((string) $mail->getSubject())), 100));

            $failed || $this->forSales($mail, $head, $email, true);

            return null;
        }

        if (! $thread && $this->forSales($mail, $head, $email, false)) {
            return null;
        }

        $id = $this->id($head, $email, $mail);

        if (TicketMessage::where('message_id', $id)->exists()) {
            return null;
        }

        [$name, $text, $files] = $this->content($mail, $email);

        try {
            // The secret in the thread is not enough. The email also has to come from somebody of this ticket.
            if ($thread && $thread->status !== 'spam' && $this->tickets->mayWrite($thread, $email) && ! $thread->closed_at?->lt(now()->subDays(30))) {
                $this->tickets->answered($thread, $text, $files, $name, $email, $id);

                return $thread;
            }

            $many = Ticket::where('email', $email)->where('channel', 'email')->where('created_at', '>', now()->subHour())->count() >= self::PER_HOUR;
            $ticket = $this->tickets->open([
                'subject' => $this->subject((string) $mail->getSubject()), 'name' => $name, 'email' => $email, 'channel' => 'email', ...($many ? ['status' => 'spam'] : []),
            ], $text, $files, messageId: $id);
            $thread && $ticket->record("looks like an answer to {$thread->number}, from another address");

            return $ticket;
        } finally {
            foreach ($files as $file) {
                @unlink($file->getPathname());
            }
        }
    }

    private function thread(string $text): ?Ticket
    {
        if (! preg_match('/ticket\.([a-z0-9]{40})\.\d+@/i', $text, $found)) {
            return null;
        }

        $ticket = Ticket::with('mergedInto')->where('token', Str::lower($found[1]))->first();

        return $ticket?->mergedInto ?? $ticket;
    }

    /** What people outside may send, here and on the website. */
    public static function fileRules(): array
    {
        return ['file', 'max:'.config('office.max_upload_kb'), 'mimes:'.config('office.support.files'), 'extensions:'.config('office.support.files')];
    }
}
