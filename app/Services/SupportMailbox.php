<?php

namespace App\Services;

use App\Mail\TicketMail;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Notifications\OfficeNotification;
use Carbon\CarbonImmutable;
use DOMDocument;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Throwable;
use Webklex\PHPIMAP\Client;
use Webklex\PHPIMAP\ClientManager;
use Webklex\PHPIMAP\Message;

/** Reads the mailbox of support and turns every email into a ticket, or into an answer on one. */
class SupportMailbox
{
    /** New tickets from one address within an hour. What comes on top is kept, but among the spam and without an answer. */
    private const PER_HOUR = 15;

    public function __construct(private TicketService $tickets) {}

    /** @return int how many emails were taken */
    public function read(): int
    {
        $settings = Setting::support();

        if ($settings['mailbox_on'] !== '1') {
            return 0;
        }

        $folder = $this->connect($settings)->getFolderByPath($settings['imap_folder'] ?: 'INBOX') ?? throw new \RuntimeException('The folder does not exist in this mailbox.');
        $new = $folder->query()->whereUnseen()->whereSince(CarbonImmutable::parse($settings['mailbox_since'] ?: 'today'))->leaveUnread()->limit(25)->fetchOrderAsc()->get();
        $taken = 0;

        foreach ($new as $mail) {
            $uid = 'support.mail.'.sha1($settings['imap_username'].'|'.$mail->getUid());

            try {
                $this->take($mail) && $taken++;
            } catch (Throwable $e) {
                report($e);

                // Tried again in the next minutes, but one broken email may not stop the others for ever.
                if (Cache::increment($uid) < 3) {
                    continue;
                }

                Notification::send($this->tickets->team(), new OfficeNotification('An email to support could not be read', Str::limit("From {$mail->getFrom()->first()?->mail}. Open the mailbox to read it.", 200), '/office/support', mail: true));
            }

            // Only now, so nothing gets lost when the server stops in between.
            $mail->setFlag('Seen');
        }

        return $taken;
    }

    /** Opens the mailbox without reading anything. Throws when the settings are wrong. */
    public function test(): int
    {
        $settings = Setting::support();
        $folder = $this->connect($settings)->getFolderByPath($settings['imap_folder'] ?: 'INBOX') ?? throw new \RuntimeException('The folder does not exist in this mailbox.');

        return (int) ($folder->examine()['exists'] ?? 0);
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

            return null;
        }

        $id = $this->id($head, $email, $mail);

        if (TicketMessage::where('message_id', $id)->exists()) {
            return null;
        }

        $name = Str::limit(trim(self::decode((string) $from?->personal), " \t\"'"), 250, '') ?: Str::before($email, '@');
        $text = $this->text($mail);
        [$files, $left] = $this->files($mail);
        $text .= $left ? "\n\n[Left out: ".implode(', ', $left).']' : '';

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

    private function connect(array $s): Client
    {
        $client = (new ClientManager)->make([
            'host' => $s['imap_host'], 'port' => (int) $s['imap_port'], 'encryption' => (int) $s['imap_port'] === 143 ? 'starttls' : 'ssl', 'validate_cert' => true,
            'username' => $s['imap_username'], 'password' => (string) Setting::secret('imap_password'), 'protocol' => 'imap', 'timeout' => 20,
        ]);

        return $client->connect();
    }

    /** @return array<string, string> the first of each, by its name in small letters */
    private function headers(string $raw): array
    {
        $list = [];

        foreach (preg_split('/\r?\n(?![ \t])/', $raw) ?: [] as $line) {
            [$name, $value] = [...explode(':', $line, 2), ''];
            $list[Str::lower(trim($name))] ??= trim(preg_replace('/\r?\n[ \t]+/', ' ', $value));
        }

        return $list;
    }

    private function thread(string $text): ?Ticket
    {
        if (! preg_match('/ticket\.([a-z0-9]{40})\.\d+@/i', $text, $found)) {
            return null;
        }

        $ticket = Ticket::with('mergedInto')->where('token', Str::lower($found[1]))->first();

        return $ticket?->mergedInto ?? $ticket;
    }

    private function isRobot(array $head, string $email): bool
    {
        $auto = Str::lower($head['auto-submitted'] ?? 'no');

        return ($auto !== '' && ! str_starts_with($auto, 'no')) || isset($head['x-autoreply']) || isset($head['x-autorespond']) || in_array(Str::lower($head['precedence'] ?? ''), ['bulk', 'junk', 'auto_reply', 'list'], true)
            || ($head['return-path'] ?? '') === '<>' || preg_match('/^(mailer-daemon|postmaster|no-?reply|do-?not-?reply|bounces?)@/', $email) === 1
            // What this office sends itself.
            || in_array($email, array_filter([Str::lower((string) Setting::support()['support_email']), Str::lower((string) config('mail.from.address'))]), true);
    }

    private function id(array $head, string $email, Message $mail): string
    {
        $id = trim($head['message-id'] ?? '', " <>\t");

        return $id !== '' && strlen($id) <= 250 ? $id : 'sha1:'.sha1($email.($head['date'] ?? '').($head['subject'] ?? '').$mail->getRawBody());
    }

    private function subject(string $subject): string
    {
        $subject = trim(preg_replace('/\s+/u', ' ', mb_scrub(self::decode($subject))));
        $subject = preg_replace('/^((re|fw|fwd|aw|wg)\s*:\s*)+/iu', '', $subject);

        return Str::limit(trim($subject), 250) ?: 'Request without a subject';
    }

    /** Only what the person wrote now, without the old conversation below it. */
    private function text(Message $mail): string
    {
        $text = trim($mail->getTextBody()) !== '' ? $mail->getTextBody() : self::plain($mail->getHTMLBody());
        $text = trim(str_replace(["\r\n", "\r", "\u{a0}"], ["\n", "\n", ' '], mb_scrub($text)));
        $new = $text;

        if (($at = mb_strpos($new, trim(TicketMail::LINE, '- '))) !== false) {
            $new = mb_substr($new, 0, $at);
        }

        // The line with which mail programs start the old message, and everything after it.
        $new = preg_split('/^[ \t]*(On [^\n]{5,200}(?:\n[^\n]{0,100})?wrote:|[^\n]{0,200}<[^>\n]+@[^>\n]+>\s*(wrote|aliandika)?\s*:|-{2,}\s*(Original|Forwarded) Message\s*-{2,}|_{10,})\s*$/imu', $new, 2)[0];
        $new = trim(preg_replace('/(\n>[^\n]*)+\s*(---?\s*)?$/u', '', "\n".$new));
        $new = trim(preg_replace('/\n[-\s>]+$/u', '', "\n".$new));

        return Str::limit($new !== '' ? $new : $text, 60000) ?: '(no text)';
    }

    /** Names and subjects with letters outside of English come as "=?utf-8?B?…?=". */
    private static function decode(string $text): string
    {
        return str_contains($text, '=?') ? (iconv_mime_decode($text, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8') ?: $text) : $text;
    }

    public static function plain(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        $dom = new DOMDocument;
        $before = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?>'.preg_replace(['/<(script|style|head|title)\b.*?<\/\1>/is', '/<br\s*\/?>/i', '/<\/(p|h[1-6]|blockquote|table)>/i', '/<\/(div|tr|li)>/i', '/<li\b[^>]*>/i'], ['', "\n", "\n\n$0", "\n$0", '$0- '], $html), LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($before);

        return trim(preg_replace(['/[ \t]+/', '/ *\n */', '/\n{3,}/'], [' ', "\n", "\n\n"], $dom->textContent));
    }

    /** @return array{0: list<UploadedFile>, 1: list<string>} files, and the names of those that are not allowed */
    private function files(Message $mail): array
    {
        [$files, $left] = [[], []];

        foreach ($mail->getAttachments() as $a) {
            $name = basename(str_replace('\\', '/', mb_scrub(self::decode((string) ($a->getName() ?: 'file')))));
            $content = (string) $a->getContent();

            // Logos in signatures.
            if ($a->getDisposition() === 'inline' && strlen($content) < 15000 && str_starts_with((string) $a->getMimeType(), 'image/')) {
                continue;
            }

            $path = tempnam(sys_get_temp_dir(), 'mail');
            file_put_contents($path, $content);
            $file = new UploadedFile($path, $name, null, null, true);

            if (count($files) >= 10 || validator(['f' => $file], ['f' => self::fileRules()])->fails()) {
                $left[] = $name;
                @unlink($path);
            } else {
                $files[] = $file;
            }
        }

        return [$files, $left];
    }

    /** What people outside may send, here and on the website. */
    public static function fileRules(): array
    {
        return ['file', 'max:'.config('office.max_upload_kb'), 'mimes:'.config('office.support.files'), 'extensions:'.config('office.support.files')];
    }
}
