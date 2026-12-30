<?php

namespace App\Services;

use App\Models\AssignmentRule;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\LeaveRequest;
use App\Models\MailAddress;
use App\Models\SalesActivity;
use App\Models\ScoreRule;
use App\Models\Sequence;
use App\Models\SequenceRun;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\OfficeNotification;
use App\Support\MailText;
use App\Support\Segments;
use App\Support\WorkClock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** What happens with leads by itself: who gets them, how much they are worth a call, and which emails follow. */
class AutomationService
{
    /** A new lead that nobody typed in from a list. */
    public function arrived(Lead $lead): void
    {
        $owner = $this->assign($lead);
        $this->score($lead);
        $this->startFitting($lead);
        $owner?->id !== auth()->id() && $owner?->notify(new OfficeNotification('Lead assigned to you', $lead->title(), "/office/leads/{$lead->id}", mail: true));
    }

    /** Gives it to the next person of the first rule that fits. Null when it had somebody already, or nothing fits. */
    public function assign(Lead $lead): ?User
    {
        if ($lead->owner_id) {
            return null;
        }

        return DB::transaction(function () use ($lead) {
            foreach (AssignmentRule::where('active', true)->orderBy('position')->orderBy('id')->lockForUpdate()->get() as $rule) {
                if (! $this->fits($lead, $rule->rules, $rule->match)) {
                    continue;
                }

                $people = User::active()->permission('crm.manage')->whereKey($rule->user_ids)->get()->sortBy(fn ($u) => array_search($u->id, $rule->user_ids))->values();

                if ($people->isEmpty()) {
                    continue;
                }

                // Somebody on leave is passed over, unless everybody is.
                $away = LeaveRequest::where('status', 'approved')->whereIn('user_id', $people->modelKeys())->whereDate('starts_on', '<=', today())->whereDate('ends_on', '>=', today())->pluck('user_id');
                $here = $people->whereNotIn('id', $away->all())->values();
                $people = $here->isNotEmpty() ? $here : $people;
                // The one after the last, in the order of the rule.
                $at = array_search($rule->last_user_id, $rule->user_ids);
                $next = ($at === false ? null : $people->first(fn ($u) => array_search($u->id, $rule->user_ids) > $at)) ?? $people->first();
                $rule->update(['last_user_id' => $next->id]);
                $lead->update(['owner_id' => $next->id]);
                $lead->record("went to {$next->name}, by the rule {$rule->name}");

                return $next;
            }

            return null;
        });
    }

    private function fits(Lead $lead, array $rules, string $match): bool
    {
        return Segments::apply(Lead::whereKey($lead->id), 'lead', $rules, $match)->exists();
    }

    /** Counts the points of one lead, or of all that are open. */
    public function score(?Lead $lead = null): void
    {
        $leads = fn () => $lead ? Lead::whereKey($lead->id) : Lead::open();
        $points = [];

        foreach (ScoreRule::where('active', true)->get() as $rule) {
            foreach (Segments::apply($leads(), 'lead', $rule->rules, $rule->match)->pluck('leads.id') as $id) {
                $points[$id] = ($points[$id] ?? 0) + $rule->points;
            }
        }

        // Straight to the table: a new score is no change that somebody made.
        foreach ($leads()->pluck('score', 'id') as $id => $before) {
            if ($before !== ($points[$id] ?? 0)) {
                Lead::whereKey($id)->toBase()->update(['score' => $points[$id] ?? 0]);
            }
        }

        $lead?->setRawAttributes([...$lead->getAttributes(), 'score' => $points[$lead->id] ?? 0], true);
    }

    private function startFitting(Lead $lead): void
    {
        foreach (Sequence::where('active', true)->where('auto', true)->get() as $sequence) {
            if ($this->fits($lead, $sequence->rules, $sequence->match)) {
                rescue(fn () => $this->start($sequence, $lead, User::find($lead->owner_id)), report: fn ($e) => ! $e instanceof ValidationException);
            }
        }
    }

    /** @throws ValidationException */
    public function start(Sequence $sequence, Lead|Deal $on, ?User $by, ?Contact $contact = null): SequenceRun
    {
        $fail = fn (string $why) => throw ValidationException::withMessages(['sequence_id' => $why]);
        $first = $sequence->steps()->first() ?? $fail('This sequence has no steps yet.');
        $sequence->active || $fail('This sequence is turned off.');
        $person = $on instanceof Lead ? $on : ($contact ?? $on->contact);
        $email = Str::lower((string) ($person?->email ?? ($on instanceof Deal ? $on->client->email : null)));
        $email || $fail('There is no email address for this person.');
        ($on instanceof Lead ? in_array($on->status, Lead::OPEN, true) : $on->status === 'open') || $fail('This is closed already.');
        MailAddress::isOut($email) && $fail('This person does not want automatic emails.');

        return DB::transaction(function () use ($sequence, $on, $by, $person, $email, $first, $fail) {
            // Two at once would write twice a day to the same person.
            Sequence::whereKey($sequence->id)->lockForUpdate()->first();
            SequenceRun::active()->where('email', $email)->exists() && $fail('This person is in a sequence already.');
            $run = SequenceRun::create([
                'sequence_id' => $sequence->id, $on instanceof Lead ? 'lead_id' : 'deal_id' => $on->id, 'contact_id' => $person instanceof Contact ? $person->id : null, 'user_id' => $by?->id ?? $on->owner_id,
                'email' => $email, 'name' => $person?->name ?? $on->client->name, 'next_at' => now()->addDays($first->wait_days), 'status' => 'active',
            ]);
            $on->record("started the sequence {$sequence->name}");

            return $run;
        });
    }

    /** Every minute: does the steps that are due, in the working hours. */
    public function tick(): int
    {
        if (WorkClock::make()->between(now(), now()->addMinute()) === 0) {
            return 0;
        }

        $done = 0;

        foreach (SequenceRun::active()->where('next_at', '<=', now())->whereHas('sequence', fn ($q) => $q->where('active', true))->orderBy('next_at')->limit(20)->pluck('id') as $id) {
            // Claimed first. When the server stops in between, it is late, but nobody gets an email twice.
            if (SequenceRun::active()->whereKey($id)->where('next_at', '<=', now())->update(['next_at' => now()->addHour()])) {
                $this->next(SequenceRun::with('sequence.steps', 'lead', 'deal.client', 'deal.contact', 'user')->find($id)) && $done++;
            }
        }

        return $done;
    }

    private function next(SequenceRun $run): bool
    {
        $on = $run->lead ?? $run->deal;
        $stop = match (true) {
            ! $on => 'removed',
            $on instanceof Lead && $on->status === 'converted' => 'converted',
            $on instanceof Lead && $on->status === 'lost' => 'lost',
            $on instanceof Deal && $on->status !== 'open' => 'closed',
            MailAddress::isOut($run->email) => 'unsubscribed',
            default => null,
        };

        if ($stop) {
            return $this->end($run, $stop);
        }

        $steps = $run->sequence->steps;
        $step = $steps->get($run->step);

        if (! $step) {
            return $this->end($run);
        }

        if ($step->kind === 'email') {
            // Without a mail server it waits, instead of pretending.
            if (! Setting::canSendMail()) {
                return false;
            }

            if (! app(CrmMailService::class)->step($run, $step->subject, (string) $step->body)) {
                $run->update(['tries' => $run->tries + 1]);

                return $run->tries >= 3 ? $this->end($run, 'failed') : false;
            }
        } else {
            $owner = User::active()->find($on->owner_id ?? $run->user_id);

            // Nobody is responsible yet, so it waits an hour until somebody is.
            if (! $owner) {
                return false;
            }

            $values = MailText::values($run->name, $on instanceof Lead ? $on->organization : $on->client->name, $on instanceof Lead ? $on->service : null, $owner);
            SalesActivity::create([
                'lead_id' => $run->lead_id, 'deal_id' => $run->deal_id, 'client_id' => $on->client_id, 'type' => $step->kind, 'subject' => Str::limit(MailText::fill($step->subject, $values), 250),
                'notes' => $step->body ? MailText::fill($step->body, $values) : null, 'due_at' => now()->addHours(2), 'owner_id' => $owner->id,
            ]);
            $owner->notify(new OfficeNotification('Follow-up planned for you', MailText::fill($step->subject, $values), $on instanceof Deal ? $on->url() : "/office/leads/{$on->id}"));
        }

        // Only the run that is still going: the person may have answered in the meantime.
        $after = $steps->get($run->step + 1);
        SequenceRun::active()->whereKey($run->id)->update($after
            ? ['step' => $run->step + 1, 'tries' => 0, 'next_at' => now()->addDays($after->wait_days)]
            : ['step' => $run->step + 1, 'status' => 'finished', 'finished_at' => now(), 'next_at' => null]);

        return true;
    }

    private function end(SequenceRun $run, ?string $reason = null): bool
    {
        $run->update(['status' => $reason ? 'stopped' : 'finished', 'reason' => $reason, 'finished_at' => now(), 'next_at' => null]);

        return false;
    }
}
