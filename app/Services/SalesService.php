<?php

namespace App\Services;

use App\Models\Client;
use App\Models\CustomField;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Models\Quotation;
use App\Models\SalesActivity;
use App\Models\User;
use App\Notifications\OfficeNotification;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

class SalesService
{
    /**
     * The lead becomes a client, or a contact of one that is there already, and usually a deal.
     *
     * @param  array{client_id?: ?int, client_name?: ?string, title?: ?string, pipeline_id?: ?int, currency?: string, value?: int, expected_on?: ?string}  $data  without a title there is no deal
     */
    public function convert(Lead $lead, array $data = []): Client|Deal
    {
        return DB::transaction(function () use ($lead, $data) {
            $locked = Lead::with('tags')->lockForUpdate()->findOrFail($lead->id);

            if ($locked->status === 'converted') {
                throw ValidationException::withMessages(['client_id' => 'This lead has been converted already.']);
            }

            // Whoever converts a lead that nobody has takes it on.
            $owner = $locked->owner_id ?? auth()->id();
            $client = Client::find($data['client_id'] ?? null) ?? Client::create([
                'name' => ($data['client_name'] ?? null) ?: $locked->title(), 'email' => $locked->email, 'phone' => $locked->phone, 'owner_id' => $owner, 'status' => 'prospect', 'source' => $locked->source,
                'custom' => CustomField::carry($locked->custom, 'client'),
            ]);
            $contact = $client->contacts()->where('email', $locked->email)->first()
                ?? $client->contacts()->create(['name' => $locked->name, 'email' => $locked->email, 'phone' => $locked->phone, 'is_primary' => $client->contacts()->doesntExist()]);
            $client->tags()->syncWithoutDetaching($locked->tags->modelKeys());
            $client->record("came from the lead {$locked->name}");
            $locked->contacts()->update(['client_id' => $client->id]);
            $locked->update(['status' => 'converted', 'closed_at' => now(), 'client_id' => $client->id, 'owner_id' => $owner, 'lost_reason' => null, 'lost_note' => null]);
            $locked->record("converted it to {$client->name}");
            $locked->emails()->update(['client_id' => $client->id, 'contact_id' => $contact->id]);
            CrmMailService::stopRuns('converted', lead: $locked->id);

            if (blank($data['title'] ?? null)) {
                return $client;
            }

            $deal = $this->create([
                'title' => $data['title'], 'client_id' => $client->id, 'contact_id' => $contact->id, 'lead_id' => $locked->id, 'owner_id' => $owner, 'source' => $locked->source, 'pipeline_id' => $data['pipeline_id'] ?? null,
                'currency' => $data['currency'] ?? 'TZS', 'value' => $data['value'] ?? $locked->value, 'expected_on' => $data['expected_on'] ?? $locked->expected_on, 'custom' => CustomField::carry($locked->custom, 'deal'),
            ]);
            $deal->tags()->sync($locked->tags->modelKeys());
            $locked->contacts()->update(['deal_id' => $deal->id]);
            $locked->emails()->update(['deal_id' => $deal->id]);

            return $deal;
        });
    }

    /** @param array<string, mixed> $data with a pipeline_id, a pipeline_stage_id, or neither for the first of all */
    public function create(array $data): Deal
    {
        return DB::transaction(function () use ($data) {
            $stage = isset($data['pipeline_stage_id']) ? PipelineStage::findOrFail($data['pipeline_stage_id'])
                : (Pipeline::with('stages')->find($data['pipeline_id'] ?? null) ?? Pipeline::choices()->first())?->stages->first();

            if (! $stage) {
                throw ValidationException::withMessages(['pipeline_id' => 'This pipeline has no stages yet.']);
            }

            $deal = Deal::create([...$data, 'pipeline_id' => $stage->pipeline_id, 'pipeline_stage_id' => $stage->id, 'status' => 'open', 'stage_since' => now()]);
            $deal->record('added the deal');
            $this->arrived($deal, $stage);

            return $deal;
        });
    }

    /** Puts a deal in a stage, also of another pipeline. A closed one opens again. */
    public function move(Deal $deal, PipelineStage $stage): void
    {
        DB::transaction(function () use ($deal, $stage) {
            $locked = Deal::lockForUpdate()->findOrFail($deal->id);

            if ($locked->status === 'open' && $locked->pipeline_stage_id === $stage->id) {
                return;
            }

            $was = $locked->status;
            $locked->update(['pipeline_id' => $stage->pipeline_id, 'pipeline_stage_id' => $stage->id, 'status' => 'open', 'closed_at' => null, 'lost_reason' => null, 'lost_note' => null, 'stage_since' => now(), 'cold_told_at' => null]);
            $locked->record(($was === 'open' ? 'moved it to ' : 'opened it again in ').$stage->name);
            $this->arrived($locked, $stage);
        });
        $deal->refresh();
    }

    public function win(Deal $deal): void
    {
        $this->close($deal, 'won');
        $deal->client()->first()?->becomeActive();
    }

    public function lose(Deal $deal, string $reason, ?string $note = null): void
    {
        $this->close($deal, 'lost', $reason, $note);
    }

    private function close(Deal $deal, string $result, ?string $reason = null, ?string $note = null): void
    {
        $changed = DB::transaction(function () use ($deal, $result, $reason, $note) {
            $locked = Deal::lockForUpdate()->findOrFail($deal->id);

            if ($locked->status === $result) {
                return false;
            }

            $locked->update(['status' => $result, 'closed_at' => now(), 'lost_reason' => $reason, 'lost_note' => $note]);
            $locked->moves()->create(['pipeline_stage_id' => $locked->pipeline_stage_id, 'result' => $result, 'user_id' => auth()->id(), 'moved_at' => now()]);
            CrmMailService::stopRuns('closed', deal: $locked->id);
            $locked->record($result === 'won' ? 'won the deal' : 'lost the deal: '.str_replace('_', ' ', (string) $reason));

            return true;
        });
        $deal->refresh();

        if ($changed && $result === 'won') {
            $people = User::active()->whereKey($deal->owner_id)->whereKeyNot(auth()->id() ?? 0)->get();
            Notification::send($people, new OfficeNotification('Deal won', "{$deal->title}, ".Money::format($deal->value, $deal->currency), $deal->url()));
        }
    }

    /** Keeps the way of the deal, and plans what always has to happen in this stage. */
    private function arrived(Deal $deal, PipelineStage $stage): void
    {
        $deal->moves()->create(['pipeline_stage_id' => $stage->id, 'user_id' => auth()->id(), 'moved_at' => now()]);
        $owner = $deal->owner_id ?? auth()->id();

        if ($stage->todo && $owner && $deal->contacts()->whereNull('done_at')->where('subject', $stage->todo)->doesntExist()) {
            $due = now()->addDays($stage->todo_days ?? 1)->setTime(9, 0);
            SalesActivity::create(['deal_id' => $deal->id, 'client_id' => $deal->client_id, 'type' => 'task', 'subject' => $stage->todo, 'due_at' => $due->isWeekend() ? $due->nextWeekday()->setTime(9, 0) : $due, 'owner_id' => $owner]);
        }
    }

    /** A quotation went out: its deal comes to the stage for that, unless it is further already. */
    public function quoted(Quotation $quotation): void
    {
        $deal = $quotation->deal()->with('stage')->first();
        $stage = $deal ? PipelineStage::where('pipeline_id', $deal->pipeline_id)->where('on_quote', true)->orderBy('position')->first() : null;

        if ($stage && $deal->status === 'open' && $deal->stage->position < $stage->position) {
            $this->move($deal, $stage);
        }
    }

    /**
     * The client said yes or no, online or to somebody in the office.
     *
     * @param  array{decided_name: string, decision_note?: ?string, strokes?: ?array, decided_ip?: ?string}  $data
     */
    public function decide(Quotation $quotation, bool $accept, array $data): void
    {
        DB::transaction(function () use ($quotation, $accept, $data) {
            $locked = Quotation::with('deal', 'client')->lockForUpdate()->findOrFail($quotation->id);

            // Staff may record a late yes. The client cannot give one online.
            if ($locked->status !== 'sent' || (! auth()->check() && $locked->displayStatus() === 'expired')) {
                throw ValidationException::withMessages(['decision' => 'This quotation can no longer be answered.']);
            }

            $locked->update([...$data, 'status' => $accept ? 'accepted' : 'declined', 'decided_at' => now()]);
            $locked->record(($accept ? 'accepted' : 'declined').": {$data['decided_name']}");

            if ($accept) {
                $locked->client?->becomeActive();
            }

            if ($accept && $locked->deal) {
                // What was agreed counts from now on, instead of the first guess.
                $locked->deal->update(['value' => $locked->subtotal - $locked->discount, 'currency' => $locked->currency]);
                $this->win($locked->deal);
            }
        });

        $people = User::active()->whereIn('id', array_filter([$quotation->created_by, $quotation->deal?->owner_id, $quotation->client?->owner_id]))->whereKeyNot(auth()->id() ?? 0)->get();
        Notification::send($people, new OfficeNotification($accept ? 'Quotation accepted' : 'Quotation declined', trim("{$quotation->number}, {$data['decided_name']}. ".($data['decision_note'] ?? '')), "/office/quotations/{$quotation->id}", mail: true));
    }

    /** Once a day: tells people which of their deals nobody has touched for too long. */
    public function warnCold(): void
    {
        $deals = Deal::cold()->whereNotNull('owner_id')->where(fn ($q) => $q->whereNull('cold_told_at')->orWhere('cold_told_at', '<', now()->subWeek()))->get(['id', 'title', 'owner_id']);

        foreach ($deals->groupBy('owner_id') as $owner => $list) {
            User::active()->find($owner)?->notify(new OfficeNotification(count($list) === 1 ? 'A deal is getting cold' : count($list).' deals are getting cold', $list->take(5)->pluck('title')->implode(', '), count($list) === 1 ? $list[0]->url() : '/office/crm', mail: true));
        }

        Deal::whereKey($deals->modelKeys())->toBase()->update(['cold_told_at' => now()]);
    }
}
