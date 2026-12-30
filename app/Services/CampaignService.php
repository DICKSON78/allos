<?php

namespace App\Services;

use App\Mail\CrmMail;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\Client;
use App\Models\Contact;
use App\Models\Lead;
use App\Models\MailAddress;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\OfficeNotification;
use App\Support\MailText;
use App\Support\Segments;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/** One email to everybody who fits, slowly enough for the mail server, and never to somebody who said no. */
class CampaignService
{
    /**
     * Who would get it today, each address once.
     *
     * @return array{people: Collection<string, array<string, mixed>>, out: int, without: int}
     */
    public function audience(Campaign $campaign): array
    {
        $people = collect();
        $without = 0;

        if ($campaign->on === 'lead') {
            foreach (Segments::apply(Lead::query(), 'lead', $campaign->rules, $campaign->match)->lazyById(500, 'leads.id', 'id') as $l) {
                $people[Str::lower($l->email)] ??= ['lead_id' => $l->id, 'client_id' => $l->client_id, 'contact_id' => null, 'name' => $l->name];
            }
        } else {
            foreach (Segments::apply(Client::with(['contacts' => fn ($q) => $q->orderByDesc('is_primary')->orderBy('id')]), 'client', $campaign->rules, $campaign->match)->lazyById(500, 'clients.id', 'id') as $c) {
                $to = $c->contacts->filter(fn ($p) => $p->email)->take($campaign->everybody ? 100 : 1)->map(fn (Contact $p) => [$p->email, $p->id, $p->name]);

                if ($to->isEmpty() && $c->email) {
                    $to = collect([[$c->email, null, $c->name]]);
                }

                $to->isEmpty() && $without++;
                $to->each(function ($p) use ($people, $c) {
                    $people[Str::lower($p[0])] ??= ['lead_id' => null, 'client_id' => $c->id, 'contact_id' => $p[1], 'name' => $p[2]];
                });
            }
        }

        $out = collect();
        $people->keys()->chunk(1000)->each(fn ($part) => $out->push(...MailAddress::out()->whereIn('email', $part->all())->pluck('email')));

        return ['people' => $people->except($out->all()), 'out' => $out->count(), 'without' => $without];
    }

    /** Now, or at a time that was chosen. Who gets it is decided when it starts. */
    public function start(Campaign $campaign, ?string $at): void
    {
        CrmMailService::ready();
        abort_unless($campaign->status === 'draft', 422, 'This campaign was started already.');

        if ($this->audience($campaign)['people']->isEmpty()) {
            throw ValidationException::withMessages(['rules' => 'Nobody fits these conditions.']);
        }

        $campaign->update(['status' => 'scheduled', 'send_at' => $at ?? now()]);
        $campaign->record($at ? 'planned it for '.$campaign->send_at->format('j M Y H:i') : 'started it');
    }

    /** To the person who writes it, to see how it looks. */
    public function try(Campaign $campaign, User $by): void
    {
        CrmMailService::ready();
        $values = MailText::values($by->name, 'Example Ltd', 'Software Development', $by);

        try {
            Mail::to($by->email, $by->name)->send(new CrmMail('[Test] '.MailText::fill($campaign->subject, $values), MailText::fill($campaign->body, $values, true), 'test.'.Str::lower(Str::random(40)).'@'.self::host(), $by, unsubscribe: MailAddress::of($by->email)->url(), campaign: true, plain: MailText::fill($campaign->body, $values)));
        } catch (Throwable $e) {
            report($e);

            throw ValidationException::withMessages(['test' => 'The email could not be sent. Check the mail settings.']);
        }
    }

    /** Every minute: starts what is due, and sends the next few. */
    public function tick(): int
    {
        foreach (Campaign::where('status', 'scheduled')->where('send_at', '<=', now())->get() as $campaign) {
            $this->fill($campaign);
        }

        // It went out or not, nobody knows. Better one too few than one twice.
        CampaignRecipient::where('status', 'sending')->where('sent_at', '<', now()->subMinutes(15))->update(['status' => 'failed', 'error' => 'The server stopped while it was being sent.']);
        $hour = max(1, (int) Setting::crm()['campaign_per_hour']);
        $free = min($hour - CampaignRecipient::where('sent_at', '>', now()->subHour())->count(), (int) ceil($hour / 30), 30);
        $sent = 0;

        // Nobody likes an advertisement at night.
        if (! Setting::canSendMail() || now()->hour < 7 || now()->hour >= 21) {
            return 0;
        }

        foreach (Campaign::with('user')->where('status', 'sending')->orderBy('started_at')->get() as $campaign) {
            while ($free > 0 && ($one = $campaign->recipients()->where('status', 'waiting')->orderBy('id')->first())) {
                // Paused in another window?
                if (Campaign::whereKey($campaign->id)->value('status') !== 'sending') {
                    break;
                }

                if (CampaignRecipient::whereKey($one->id)->where('status', 'waiting')->update(['status' => 'sending', 'sent_at' => now()])) {
                    $this->send($campaign, $one) && $sent++;
                    $free--;
                }
            }

            if ($campaign->recipients()->whereIn('status', ['waiting', 'sending'])->doesntExist() && Campaign::whereKey($campaign->id)->where('status', 'sending')->update(['status' => 'finished', 'finished_at' => now()])) {
                $campaign->user?->notify(new OfficeNotification('Campaign sent', $campaign->name, $campaign->url()));
            }
        }

        return $sent;
    }

    /** From now on the list and the links stay as they are. */
    private function fill(Campaign $campaign): void
    {
        DB::transaction(function () use ($campaign) {
            if (! Campaign::whereKey($campaign->id)->where('status', 'scheduled')->update(['status' => 'sending', 'started_at' => now()])) {
                return;
            }

            $this->audience($campaign)['people']->map(fn ($p, $email) => [...$p, 'campaign_id' => $campaign->id, 'email' => $email, 'token' => Str::lower(Str::random(40))])->values()
                ->chunk(500)->each(fn ($part) => CampaignRecipient::insert($part->all()));
            $campaign->update(['links' => MailText::links($campaign->body)]);
        });
    }

    private function send(Campaign $campaign, CampaignRecipient $to): bool
    {
        $address = MailAddress::of($to->email);

        // Somebody may have said no since the list was made.
        if ($address->out_at) {
            $to->update(['status' => 'skipped', 'sent_at' => null, 'error' => 'Does not want mailings.']);

            return false;
        }

        $person = $to->lead ?? $to->client;
        $values = MailText::values($to->name, $person instanceof Lead ? $person->organization : $person?->name, $person instanceof Lead ? $person->service : null, $campaign->user);
        $links = collect($campaign->links ?? [])->mapWithKeys(fn ($url, $i) => [$url => url("/c/{$to->token}/{$i}")])->all();

        try {
            Mail::to($to->email, $to->name)->send(new CrmMail(MailText::fill($campaign->subject, $values), MailText::fill($campaign->body, $values, true), "camp.{$to->token}@".self::host(), $campaign->user, unsubscribe: $address->url(), campaign: true, links: $links, plain: MailText::fill($campaign->body, $values)));
        } catch (Throwable $e) {
            report($e);
            $to->update(['status' => 'failed', 'error' => Str::limit($e->getMessage(), 250)]);

            return false;
        }

        return $to->update(['status' => 'sent']);
    }

    private static function host(): string
    {
        return parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost';
    }

    /** @return array<string, int> */
    public function figures(Campaign $campaign): array
    {
        $r = $campaign->recipients()->toBase()->selectRaw("count(*) people, sum(status in ('waiting', 'sending')) waiting, sum(status in ('sent', 'bounced')) sent, sum(status = 'bounced') bounced, sum(status = 'failed') failed, sum(status = 'skipped') skipped, sum(clicked_at is not null) clicked, sum(replied_at is not null) replied, sum(out_at is not null) `out`")->first();

        return array_map(intval(...), (array) $r);
    }
}
