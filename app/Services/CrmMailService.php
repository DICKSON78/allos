<?php

namespace App\Services;

use App\Mail\CrmMail;
use App\Models\CampaignRecipient;
use App\Models\Client;
use App\Models\Contact;
use App\Models\CrmEmail;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\MailAddress;
use App\Models\SalesActivity;
use App\Models\SequenceRun;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\OfficeNotification;
use App\Support\MailText;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Emails with leads and clients: writes them, and puts the answers where they belong. */
class CrmMailService
{
    /** The people who can be written to about something. The first is the usual one. */
    public function people(Lead|Client|Deal $on): array
    {
        if ($on instanceof Lead) {
            return [['id' => 0, 'name' => $on->name, 'email' => $on->email]];
        }

        $client = $on instanceof Deal ? $on->client : $on;
        $first = $on instanceof Deal ? $on->contact_id : null;
        $people = $client->contacts()->whereNotNull('email')->get()->sortBy(fn ($c) => [$c->id === $first ? 0 : 1, $c->is_primary ? 0 : 1, $c->name])->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'email' => $c->email])->values();

        return $client->email && ! $people->contains(fn ($p) => Str::lower($p['email']) === Str::lower($client->email)) ? [...$people->all(), ['id' => 0, 'name' => $client->name, 'email' => $client->email]] : $people->all();
    }

    /**
     * An email of one person to one person.
     *
     * @param  array{subject: string, body: string, contact_id?: ?int}  $data
     * @param  list<UploadedFile>  $files
     */
    public function write(Lead|Client|Deal $on, array $data, User $by, array $files = [], ?CrmEmail $answer = null): CrmEmail
    {
        self::ready();
        $to = $answer ? ['id' => (int) $answer->contact_id, 'name' => $answer->name, 'email' => $answer->email]
            : collect($this->people($on))->firstWhere('id', (int) ($data['contact_id'] ?? 0)) ?? throw ValidationException::withMessages(['contact_id' => 'There is no email address for this person.']);
        $values = $on instanceof Lead ? MailText::valuesOf($on, $by) : MailText::values($to['name'], $on instanceof Deal ? $on->client->name : $on->name, null, $by);
        $email = $this->make($on, $to, MailText::fill($data['subject'], $values), $data['body'], $by, $answer?->token);
        array_map(fn ($f) => $email->attach($f, $by->id), $files);

        if (! $this->deliver($email, $by, $values, $answer?->message_id)) {
            throw ValidationException::withMessages(['body' => 'The email could not be sent. It is kept here, so you can try again. Check the mail settings if it happens again.']);
        }

        // Written to by hand counts as a contact, what goes out by itself does not.
        $this->log($email, $by->id);

        if ($on instanceof Lead && $on->status === 'new') {
            $on->update(['status' => 'contacted']);
            $on->record('moved it to contacted');
        }

        return $email;
    }

    /** One step of a sequence. False when it could not be sent. */
    public function step(SequenceRun $run, string $subject, string $body): bool
    {
        $on = $run->lead ?? $run->deal;
        $values = $on instanceof Lead ? MailText::valuesOf($on, $run->user) : MailText::values($run->name, $on->client->name, null, $run->user);
        $last = CrmEmail::where('sequence_run_id', $run->id)->latest('id')->first();
        // A second try takes the email that is there already.
        $email = $last?->status === 'failed' ? $last : $this->make($on, ['id' => $run->contact_id, 'name' => $run->name, 'email' => $run->email], MailText::fill($subject, $values), $body, $run->user, $last?->token, $run->id);

        return $this->deliver($email, $run->user, $values, null, MailAddress::of($run->email)->url());
    }

    /** Sends one that failed once more. */
    public function again(CrmEmail $email, User $by): void
    {
        self::ready();
        abort_unless($email->status === 'failed' && ! $email->from_client && ! $email->sequence_run_id, 422, 'This email was sent already.');

        // The words were filled in when it was written.
        if (! $this->deliver($email, $by)) {
            throw ValidationException::withMessages(['email' => 'It could not be sent this time either.']);
        }

        $this->log($email, $by->id);
    }

    public static function ready(): void
    {
        if (! Setting::canSendMail()) {
            throw ValidationException::withMessages(['body' => 'Email is not set up yet. An administrator can do it under Settings.']);
        }
    }

    private function make(Lead|Client|Deal $on, array $to, string $subject, string $body, ?User $by, ?string $token = null, ?int $run = null): CrmEmail
    {
        return CrmEmail::create([
            'token' => $token ?? Str::lower(Str::random(40)), ...self::belongs($on), 'contact_id' => $to['id'] ?: null, 'user_id' => $by?->id, 'sequence_run_id' => $run,
            'email' => Str::lower($to['email']), 'name' => $to['name'], 'subject' => Str::limit($subject, 250, ''), 'body' => $body, 'status' => 'sending',
        ]);
    }

    /** @return array<string, ?int> */
    private static function belongs(Lead|Client|Deal $on): array
    {
        return match (true) {
            $on instanceof Lead => ['lead_id' => $on->id, 'client_id' => $on->client_id],
            $on instanceof Deal => ['deal_id' => $on->id, 'client_id' => $on->client_id, 'lead_id' => $on->lead_id],
            default => ['client_id' => $on->id],
        };
    }

    private function deliver(CrmEmail $email, ?User $by, array $values = [], ?string $answers = null, ?string $unsubscribe = null): bool
    {
        $markdown = MailText::fill($email->body, $values, true);
        // What is kept is what the person read.
        $email->update(['body' => MailText::fill($email->body, $values), 'message_id' => $email->messageId()]);

        try {
            Mail::to($email->email, $email->name)->send(new CrmMail($email->subject, $markdown, $email->message_id, $by, $answers, $unsubscribe, files: $email->attachments()->get(), plain: $email->body));
        } catch (Throwable $e) {
            report($e);
            $email->update(['status' => 'failed', 'error' => Str::limit($e->getMessage(), 250)]);

            return false;
        }

        $email->update(['status' => 'sent', 'error' => null]);

        return true;
    }

    private function log(CrmEmail $email, ?int $owner): void
    {
        SalesActivity::create([...$email->only('lead_id', 'client_id', 'deal_id'), 'crm_email_id' => $email->id, 'type' => 'email', 'subject' => $email->subject, 'done_at' => now(), 'owner_id' => $owner]);
    }

    /**
     * What an email answers, when that was one of ours.
     *
     * @param  string  $text  the headers In-Reply-To and References
     */
    public function thread(string $text): CrmEmail|CampaignRecipient|null
    {
        if (preg_match('/crm\.([a-z0-9]{40})\.\d+@/i', $text, $found)) {
            return CrmEmail::where('token', Str::lower($found[1]))->latest('id')->first();
        }

        return preg_match('/camp\.([a-z0-9]{40})@/i', $text, $found) ? CampaignRecipient::firstWhere('token', Str::lower($found[1])) : null;
    }

    /** The secret in the thread is not enough. The answer also has to come from the person, or from somebody at the same client. */
    public function mayAnswer(CrmEmail|CampaignRecipient $thread, string $email): bool
    {
        $email = Str::lower($email);

        return Str::lower($thread->email) === $email || ($thread->client_id && Contact::where('client_id', $thread->client_id)->where('email', $email)->exists());
    }

    /**
     * Keeps an email that came in, and tells whoever is responsible.
     *
     * @param  array{email: string, name: string, subject: string, body: string, message_id: string}  $mail
     * @param  list<UploadedFile>  $files
     */
    public function received(array $mail, array $files, CrmEmail|CampaignRecipient|Lead|Client $on): CrmEmail
    {
        $mail['email'] = Str::lower($mail['email']);
        $email = DB::transaction(function () use ($mail, $files, $on) {
            $links = $on instanceof Lead || $on instanceof Client ? self::belongs($on) : $on->only($on instanceof CrmEmail ? ['lead_id', 'client_id', 'deal_id'] : ['lead_id', 'client_id']);

            // The lead may have become a client since we wrote.
            if (($links['lead_id'] ?? null) && ! ($links['client_id'] ?? null)) {
                $links['client_id'] = Lead::whereKey($links['lead_id'])->value('client_id');
            }

            $email = CrmEmail::create([
                ...$mail, ...$links, 'subject' => Str::limit($mail['subject'], 250, ''), 'name' => Str::limit($mail['name'], 250, ''), 'token' => $on instanceof CrmEmail ? $on->token : Str::lower(Str::random(40)), 'from_client' => true, 'status' => 'received',
                'contact_id' => Contact::where('client_id', $links['client_id'] ?? 0)->where('email', $mail['email'])->value('id'), 'user_id' => null,
            ]);
            array_map(fn ($f) => $email->attach($f, null), $files);
            $on instanceof CampaignRecipient && $on->update(['replied_at' => $on->replied_at ?? now()]);
            // Whoever answers does not get the next automatic email.
            self::stopRuns('answered', $mail['email'], $links['lead_id'] ?? null, $links['deal_id'] ?? null);

            return $email;
        });
        $lead = $email->lead;
        $owner = $email->deal?->owner_id ?? $email->client?->owner_id ?? $lead?->owner_id ?? ($on instanceof CrmEmail ? $on->user_id : null);
        $this->log($email, null);
        $lead && app(AutomationService::class)->score($lead);
        $people = User::active()->whereKey($owner)->get();
        Notification::send($people->isNotEmpty() ? $people : User::active()->permission('crm.manage')->get(), new OfficeNotification("Email from {$email->name}", Str::limit("{$email->subject}: {$email->body}", 200), $email->url(), mail: $people->isNotEmpty()));

        return $email;
    }

    /** An email of ours that came back. Only when the address does not exist, nothing more is sent there. */
    public function bounced(CrmEmail|CampaignRecipient $thread, string $report): void
    {
        $gone = preg_match('/^(Status:\s*5\.|Diagnostic-Code:.*\b5\d\d[ -])/mi', $report) === 1;

        if ($thread instanceof CampaignRecipient) {
            $thread->update(['status' => 'bounced', 'error' => $gone ? 'The address does not exist or refuses our emails.' : 'It came back.']);
        } else {
            CrmEmail::where('token', $thread->token)->where('from_client', false)->latest('id')->first()?->update(['status' => 'failed', 'error' => $gone ? 'The address does not exist or refuses our emails.' : 'It came back.']);
            User::active()->find($thread->user_id)?->notify(new OfficeNotification('Your email came back', "{$thread->email}: {$thread->subject}", $thread->url(), mail: true));
        }

        if ($gone) {
            $this->out($thread->email, 'bounce');
        }
    }

    public function out(string $email, string $how): void
    {
        $address = MailAddress::of($email);

        if (! $address->out_at) {
            $address->update(['out_at' => now(), 'out_how' => $how]);
        }

        self::stopRuns($how === 'bounce' ? 'bounced' : 'unsubscribed', $address->email);

        if ($how === 'link') {
            // Most likely because of the last one.
            CampaignRecipient::where('email', $address->email)->where('sent_at', '>', now()->subDays(60))->whereNull('out_at')->latest('sent_at')->first()?->update(['out_at' => now()]);
        }
    }

    public static function stopRuns(string $reason, ?string $email = null, ?int $lead = null, ?int $deal = null): void
    {
        if (! $email && ! $lead && ! $deal) {
            return;
        }

        SequenceRun::active()->where(fn ($q) => $q->when($email, fn ($o) => $o->orWhere('email', Str::lower($email)))->when($lead, fn ($o) => $o->orWhere('lead_id', $lead))->when($deal, fn ($o) => $o->orWhere('deal_id', $deal)))
            ->update(['status' => 'stopped', 'reason' => $reason, 'finished_at' => now(), 'next_at' => null]);
    }
}
