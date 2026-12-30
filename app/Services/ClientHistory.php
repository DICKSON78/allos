<?php

namespace App\Services;

use App\Models\CampaignRecipient;
use App\Models\Client;
use App\Models\Contract;
use App\Models\CrmEmail;
use App\Models\Deal;
use App\Models\DealMove;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Project;
use App\Models\Quotation;
use App\Models\SalesActivity;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Everything that ever happened with a client, from every part of the office, newest first. */
class ClientHistory
{
    public const KINDS = ['contact', 'deal', 'quotation', 'contract', 'invoice', 'project', 'ticket', 'email'];

    private const SIZE = 30;

    /**
     * @param  list<string>  $kinds  empty for all
     * @return array{items: list<array<string, mixed>>, next: ?string}
     */
    public function of(Client $client, User $user, array $kinds = [], ?string $before = null): array
    {
        $before = $before ? CarbonImmutable::parse($before)->setTimezone(config('app.timezone')) : null;
        $wanted = array_intersect($kinds ?: self::KINDS, $this->allowed($user));
        $items = collect($wanted)->flatMap(fn ($k) => $this->{$k}($client, $user, $before))
            ->filter(fn ($i) => $i['at'] && (! $before || $i['at']->lt($before)))->sortByDesc(fn ($i) => $i['at']->getTimestamp())->values();
        $page = $items->take(self::SIZE);
        // Things of the same second stay together, because the next page starts before it.
        $page = $page->concat($items->slice(self::SIZE)->takeWhile(fn ($i) => $page->isNotEmpty() && $i['at']->getTimestamp() === $page->last()['at']->getTimestamp()));

        return ['items' => $page->map(fn ($i) => [...$i, 'at' => $i['at']->toIso8601String()])->values()->all(), 'next' => $items->count() > $page->count() ? $page->last()['at']->startOfSecond()->toIso8601String() : null];
    }

    /** @return list<string> what this person may read at all */
    public function allowed(User $user): array
    {
        return array_values(array_filter(self::KINDS, fn ($k) => match ($k) {
            'contract' => $user->can('contracts.view'), 'invoice' => $user->can('finance.view') || $user->can('finance.manage'), 'ticket' => $user->can('open.support'), 'project' => $user->can('open.projects'), default => true,
        }));
    }

    private function contact(Client $client, User $user, ?CarbonImmutable $before): Collection
    {
        return $this->some(SalesActivity::with('owner:id,name', 'deal:id,title')->where('client_id', $client->id)->whereNull('crm_email_id')->whereNotNull('done_at'), 'done_at', $before)
            ->map(fn ($a) => $this->item('contact', $a->done_at, $a->subject, $a->notes, $a->deal?->url(), $a->owner?->name, $a->type));
    }

    private function deal(Client $client, User $user, ?CarbonImmutable $before): Collection
    {
        $new = $this->some(Deal::with('owner:id,name')->where('client_id', $client->id), 'created_at', $before)
            ->map(fn ($d) => $this->item('deal', $d->created_at, "New deal: {$d->title}", $this->money($d->value, $d->currency), $d->url(), $d->owner?->name));
        $closed = $this->some(DealMove::with('deal:id,title,lost_reason,value,currency', 'user:id,name')->whereNotNull('result')->whereHas('deal', fn ($q) => $q->where('client_id', $client->id)), 'moved_at', $before)
            ->map(fn ($m) => $this->item('deal', $m->moved_at, ($m->result === 'won' ? 'Deal won: ' : 'Deal lost: ').$m->deal->title, $m->result === 'won' ? $this->money($m->deal->value, $m->deal->currency) : str_replace('_', ' ', (string) $m->deal->lost_reason), $m->deal->url(), $m->user?->name, $m->result));

        return $new->concat($closed);
    }

    private function quotation(Client $client, User $user, ?CarbonImmutable $before): Collection
    {
        $of = fn (string $column) => $this->some(Quotation::with('creator:id,name')->where('client_id', $client->id)->whereNotNull($column), $column, $before);

        return $of('sent_at')->map(fn ($q) => $this->item('quotation', $q->sent_at, "Quotation {$q->number} sent", $q->title.', '.$this->money($q->total, $q->currency), "/office/quotations/{$q->id}", $q->creator?->name))
            ->concat($of('decided_at')->map(fn ($q) => $this->item('quotation', $q->decided_at, "Quotation {$q->number} {$q->status}", trim("{$q->decided_name}. {$q->decision_note}"), "/office/quotations/{$q->id}", null, $q->status === 'accepted' ? 'won' : 'lost')));
    }

    private function contract(Client $client, User $user, ?CarbonImmutable $before): Collection
    {
        $of = fn (string $column) => $this->some(Contract::where('client_id', $client->id)->whereNotNull($column), $column, $before);

        return $of('sent_at')->map(fn ($c) => $this->item('contract', $c->sent_at, "Contract {$c->number} sent", $c->title, "/office/contracts/{$c->id}"))
            ->concat($of('decided_at')->map(fn ($c) => $this->item('contract', $c->decided_at, "Contract {$c->number} ".($c->status === 'declined' ? 'declined' : 'signed'), $c->title, "/office/contracts/{$c->id}", $c->decided_name, $c->status === 'declined' ? 'lost' : 'won')))
            ->concat($of('terminated_at')->map(fn ($c) => $this->item('contract', $c->terminated_at, "Contract {$c->number} ended", $c->end_reason, "/office/contracts/{$c->id}", null, 'lost')));
    }

    private function invoice(Client $client, User $user, ?CarbonImmutable $before): Collection
    {
        // Dates without a time. The creation time puts them in the right order within the day.
        $url = fn (int $id) => $user->can('finance.manage') ? "/office/invoices/{$id}" : null;
        $sent = $this->some(Invoice::where('client_id', $client->id)->whereNotIn('status', ['draft', 'cancelled']), 'created_at', $before)
            ->map(fn ($i) => $this->item('invoice', $i->created_at, "Invoice {$i->number}", $this->money($i->total, $i->currency), $url($i->id)));
        $paid = $this->some(Payment::with('invoice:id,number,currency')->whereHas('invoice', fn ($q) => $q->where('client_id', $client->id)), 'created_at', $before)
            ->map(fn ($p) => $this->item('invoice', $p->created_at, "Payment for {$p->invoice->number}", $this->money($p->amount, $p->invoice->currency), $url($p->invoice_id), null, 'won'));

        return $sent->concat($paid);
    }

    private function project(Client $client, User $user, ?CarbonImmutable $before): Collection
    {
        return $this->some(Project::with('owner:id,name')->visibleTo($user)->where('client_id', $client->id), 'created_at', $before)
            ->map(fn ($p) => $this->item('project', $p->created_at, "Project started: {$p->name}", null, "/office/projects/{$p->id}", $p->owner?->name));
    }

    private function ticket(Client $client, User $user, ?CarbonImmutable $before): Collection
    {
        $mine = fn () => Ticket::visibleTo($user)->where('client_id', $client->id)->where('status', '!=', 'spam')->whereNull('merged_into_id');

        return $this->some($mine(), 'created_at', $before)->map(fn ($t) => $this->item('ticket', $t->created_at, "Ticket {$t->number}: {$t->subject}", null, $t->url(), $t->name))
            ->concat($this->some($mine()->whereNotNull('resolved_at'), 'resolved_at', $before)->map(fn ($t) => $this->item('ticket', $t->resolved_at, "Ticket {$t->number} solved", $t->rating ? "{$t->rating} of 5 stars" : null, $t->url(), null, 'won')));
    }

    private function email(Client $client, User $user, ?CarbonImmutable $before): Collection
    {
        $mails = $this->some(CrmEmail::with('user:id,name')->where('client_id', $client->id)->whereIn('status', ['sent', 'received']), 'created_at', $before)
            ->map(fn ($m) => $this->item('email', $m->created_at, ($m->from_client ? 'Email from ' : 'Email to ')."{$m->name}: {$m->subject}", Str::limit($m->body, 300), $m->url(), $m->from_client ? null : $m->user?->name));

        return $mails->concat($this->some(CampaignRecipient::with('campaign:id,name')->where('client_id', $client->id)->where('status', 'sent'), 'sent_at', $before)
            ->map(fn ($r) => $this->item('email', $r->sent_at, "Campaign: {$r->campaign->name}", $r->clicked_at ? "{$r->name} opened a link" : "To {$r->name}", $r->campaign->url())));
    }

    private function some(mixed $query, string $column, ?CarbonImmutable $before): Collection
    {
        return $query->when($before, fn ($q) => $q->where($column, '<', $before))->latest($column)->limit(self::SIZE * 2)->get()->toBase();
    }

    private function money(int $amount, string $currency): string
    {
        return $amount ? Money::format($amount, $currency) : '';
    }

    private function item(string $kind, mixed $at, string $title, ?string $text, ?string $url = null, ?string $by = null, ?string $type = null): array
    {
        return ['kind' => $kind, 'at' => $at, 'title' => $title, 'text' => $text ?: null, 'url' => $url, 'by' => $by, 'type' => $type];
    }
}
