<?php

namespace App\Services;

use App\Mail\TicketMail;
use App\Models\CampaignRecipient;
use App\Models\Client as Customer;
use App\Models\CrmEmail;
use App\Models\Lead;
use App\Models\Setting;
use Carbon\CarbonImmutable;
use DOMDocument;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;
use Webklex\PHPIMAP\Client;
use Webklex\PHPIMAP\ClientManager;
use Webklex\PHPIMAP\Folder;
use Webklex\PHPIMAP\Message;

/** Reads a mailbox over IMAP. What an email becomes is decided by each mailbox itself. */
abstract class Mailbox
{
    /** @return array{on: bool, host: ?string, port: ?string, username: ?string, password: ?string, folder: ?string, since: ?string} */
    abstract protected function settings(): array;

    /** Null when nothing had to be done with it. */
    abstract public function take(Message $mail): mixed;

    /** One that could not be read three times. */
    abstract protected function unreadable(Message $mail): void;

    /** @return int how many emails were taken */
    public function read(): int
    {
        $settings = $this->settings();

        if (! $settings['on']) {
            return 0;
        }

        $new = $this->folder($settings)->query()->whereUnseen()->whereSince(CarbonImmutable::parse($settings['since'] ?: 'today'))->leaveUnread()->limit(25)->fetchOrderAsc()->get();
        $taken = 0;

        foreach ($new as $mail) {
            $uid = 'support.mail.'.sha1($settings['username'].'|'.$mail->getUid());

            try {
                $this->take($mail) && $taken++;
            } catch (Throwable $e) {
                report($e);

                // Tried again in the next minutes, but one broken email may not stop the others for ever.
                if (Cache::increment($uid) < 3) {
                    continue;
                }

                $this->unreadable($mail);
            }

            // Only now, so nothing gets lost when the server stops in between.
            $mail->setFlag('Seen');
        }

        return $taken;
    }

    /** Opens the mailbox without reading anything. Throws when the settings are wrong. */
    public function test(): int
    {
        return (int) ($this->folder($this->settings())->examine()['exists'] ?? 0);
    }

    private function folder(array $settings): Folder
    {
        return $this->connect($settings)->getFolderByPath($settings['folder'] ?: 'INBOX') ?? throw new \RuntimeException('The folder does not exist in this mailbox.');
    }

    protected function connect(array $s): Client
    {
        $client = (new ClientManager)->make([
            'host' => $s['host'], 'port' => (int) $s['port'], 'encryption' => (int) $s['port'] === 143 ? 'starttls' : 'ssl', 'validate_cert' => true,
            'username' => $s['username'], 'password' => (string) $s['password'], 'protocol' => 'imap', 'timeout' => 20,
        ]);

        return $client->connect();
    }

    /** @return array<string, string> the first of each, by its name in small letters */
    protected function headers(string $raw): array
    {
        $list = [];

        foreach (preg_split('/\r?\n(?![ \t])/', $raw) ?: [] as $line) {
            [$name, $value] = [...explode(':', $line, 2), ''];
            $list[Str::lower(trim($name))] ??= trim(preg_replace('/\r?\n[ \t]+/', ' ', $value));
        }

        return $list;
    }

    protected function isRobot(array $head, string $email): bool
    {
        $auto = Str::lower($head['auto-submitted'] ?? 'no');

        return ($auto !== '' && ! str_starts_with($auto, 'no')) || isset($head['x-autoreply']) || isset($head['x-autorespond']) || in_array(Str::lower($head['precedence'] ?? ''), ['bulk', 'junk', 'auto_reply', 'list'], true)
            || ($head['return-path'] ?? '') === '<>' || preg_match('/^(mailer-daemon|postmaster|no-?reply|do-?not-?reply|bounces?)@/', $email) === 1
            // What this office sends itself.
            || in_array($email, array_filter(array_map(fn ($a) => Str::lower((string) $a), [Setting::support()['support_email'], Setting::crm()['sales_email'], config('mail.from.address')])), true);
    }

    protected function id(array $head, string $email, Message $mail): string
    {
        $id = trim($head['message-id'] ?? '', " <>\t");

        return $id !== '' && strlen($id) <= 250 ? $id : 'sha1:'.sha1($email.($head['date'] ?? '').($head['subject'] ?? '').$mail->getRawBody());
    }

    protected function subject(string $subject): string
    {
        $subject = trim(preg_replace('/\s+/u', ' ', mb_scrub(self::decode($subject))));
        $subject = preg_replace('/^((re|fw|fwd|aw|wg)\s*:\s*)+/iu', '', $subject);

        return Str::limit(trim($subject), 250) ?: 'Request without a subject';
    }

    /** Only what the person wrote now, without the old conversation below it. */
    protected function text(Message $mail): string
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
    protected static function decode(string $text): string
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
    protected function files(Message $mail): array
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

            if (count($files) >= 10 || validator(['f' => $file], ['f' => SupportMailbox::fileRules()])->fails()) {
                $left[] = $name;
                @unlink($path);
            } else {
                $files[] = $file;
            }
        }

        return [$files, $left];
    }

    protected function name(Message $mail, string $email): string
    {
        return Str::limit(trim(self::decode((string) $mail->getFrom()->first()?->personal), " \t\"'"), 250, '') ?: Str::before($email, '@');
    }

    /** @return array{0: string, 1: string, 2: list<UploadedFile>} name, text and files. The caller removes the files. */
    protected function content(Message $mail, string $email): array
    {
        [$files, $left] = $this->files($mail);

        return [$this->name($mail, $email), $this->text($mail).($left ? "\n\n[Left out: ".implode(', ', $left).']' : ''), $files];
    }

    /**
     * An answer to somebody in sales, also when it arrives in the mailbox of support, or an email of sales that came back.
     *
     * @param  array<string, string>  $head
     */
    protected function forSales(Message $mail, array $head, string $email, bool $robot): ?CrmEmail
    {
        $crm = app(CrmMailService::class);
        $thread = $crm->thread(($head['in-reply-to'] ?? '').' '.($head['references'] ?? ''));

        if ($robot) {
            $lost = preg_match('/^(mailer-daemon|postmaster)@/', $email) === 1;
            $thread = $lost ? $thread ?? $crm->thread($mail->getTextBody().' '.$mail->getRawBody()) : null;
            $thread && $crm->bounced($thread, $mail->getTextBody()."\n".$mail->getRawBody());

            return null;
        }

        return $thread && $crm->mayAnswer($thread, $email) ? $this->toSales($mail, $head, $email, $thread) : null;
    }

    protected function toSales(Message $mail, array $head, string $email, CrmEmail|CampaignRecipient|Lead|Customer $on): CrmEmail
    {
        $id = $this->id($head, $email, $mail);

        if ($known = CrmEmail::firstWhere('message_id', $id)) {
            return $known;
        }

        [$name, $text, $files] = $this->content($mail, $email);

        try {
            return app(CrmMailService::class)->received(['email' => $email, 'name' => $name, 'subject' => $this->subject((string) $mail->getSubject()), 'body' => $text, 'message_id' => $id], $files, $on);
        } finally {
            array_map(fn ($f) => @unlink($f->getPathname()), $files);
        }
    }
}
