<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Setting;
use App\Models\SlaPolicy;
use App\Models\Ticket;
use App\Models\TicketReply;
use App\Models\TicketTime;
use App\Models\User;
use App\Services\SupportMailbox;
use App\Support\Csv;
use App\Support\WorkClock;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/** How support is doing, and its settings. */
class SupportDeskController extends Controller
{
    public function report(Request $request): Response
    {
        $month = $this->month($request);
        $tickets = $this->tickets($month)->with('client:id,name', 'assignee:id,name')->get();
        $times = TicketTime::whereBetween('worked_on', [$month, $month->endOfMonth()])->with('ticket:id,client_id')->get();
        $clock = WorkClock::make();
        $first = $month->subMonths(11);
        $count = fn (string $field) => Ticket::where('status', '!=', 'spam')->whereNull('merged_into_id')->whereBetween($field, [$first, $month->endOfMonth()])->selectRaw("date_format({$field}, '%Y-%m') as month, count(*) as total")->groupBy('month')->pluck('total', 'month');
        [$opened, $solved] = [$count('created_at'), $count('resolved_at')];
        $clients = Client::whereIn('id', $tickets->pluck('client_id')->merge($times->pluck('ticket.client_id'))->filter()->unique())->pluck('name', 'id');
        $people = User::whereIn('id', $tickets->pluck('assignee_id')->merge($times->pluck('user_id'))->filter()->unique())->pluck('name', 'id');

        return Inertia::render('office/support/report', [
            'month' => $month->format('Y-m'), 'all' => $this->numbers($tickets, $times, $clock),
            'months' => collect(range(0, 11))->map(fn ($i) => $first->addMonths($i)->format('Y-m'))->map(fn ($m) => ['month' => $m, 'a' => (int) ($opened[$m] ?? 0), 'b' => (int) ($solved[$m] ?? 0)]),
            'kinds' => $tickets->countBy('kind'), 'channels' => $tickets->countBy('channel'),
            'priorities' => collect(Ticket::PRIORITIES)->map(fn ($p) => ['id' => $p, ...$this->numbers($tickets->where('priority', $p), collect(), $clock)]),
            'clients' => $clients->map(fn ($name, $id) => ['id' => $id, 'name' => $name, ...$this->numbers($tickets->where('client_id', $id), $times->where('ticket.client_id', $id), $clock)])->sortByDesc('count')->values(),
            'people' => $people->map(fn ($name, $id) => ['id' => $id, 'name' => $name, ...$this->numbers($tickets->where('assignee_id', $id), $times->where('user_id', $id), $clock)])->sortByDesc('count')->values(),
            'comments' => $tickets->whereNotNull('rating')->sortByDesc('rated_at')->take(20)->map(fn ($t) => [...$t->only('id', 'number', 'name', 'rating', 'rating_note'), 'client' => $t->client?->name])->values(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $month = $this->month($request);

        return Csv::download("support-{$month->format('Y-m')}", TicketController::CSV, $this->tickets($month)->with('client:id,name', 'assignee:id,name')->withSum('times', 'minutes')->orderBy('id')->lazy(500)->map(TicketController::line(...)));
    }

    public function settings(Request $request): Response
    {
        return Inertia::render('office/support/settings', [
            'settings' => Setting::support(), 'hasPassword' => Setting::secret('imap_password') !== null, 'mailbox' => Cache::get('support.mailbox'), 'canMail' => Setting::canSendMail(),
            'policies' => SlaPolicy::withCount('contracts')->orderByDesc('is_default')->orderBy('name')->get(), 'priorities' => Ticket::PRIORITIES, 'replies' => TicketReply::orderBy('title')->get(), 'form' => url('/support'),
        ]);
    }

    public function saveHours(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'support_from' => ['required', 'date_format:H:i'], 'support_until' => ['required', 'date_format:H:i', 'after:support_from'], 'support_days' => ['required', 'array', 'min:1'], 'support_days.*' => ['integer', 'between:1,7'],
            'support_close_days' => ['required', 'integer', 'between:1,60'],
        ], ['support_days.required' => 'Choose at least one day.']);
        Setting::put([...$data, 'support_days' => implode(',', collect($data['support_days'])->unique()->sort()->all())]);

        return $this->done('Saved. Tickets that come in from now on use these hours.');
    }

    public function saveMailbox(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'support_email' => ['required', 'email', 'max:255'], 'imap_host' => ['required', 'string', 'max:255', 'regex:/^[a-z0-9.-]+$/i'], 'imap_port' => ['required', Rule::in([993, 143])], 'imap_username' => ['required', 'string', 'max:255'],
            'imap_password' => ['nullable', 'string', 'max:255'], 'imap_folder' => ['required', 'string', 'max:255'], 'mailbox_on' => ['boolean'],
        ], ['imap_port.in' => 'Use 993, or 143 with STARTTLS.']);
        $on = (bool) ($data['mailbox_on'] ?? false);

        // An empty password field means "keep the one that is saved".
        if (filled($data['imap_password'] ?? null)) {
            $data['imap_password'] = Crypt::encryptString($data['imap_password']);
        } else {
            unset($data['imap_password']);

            if ($on && Setting::secret('imap_password') === null) {
                throw ValidationException::withMessages(['imap_password' => 'Enter the password of the mailbox.']);
            }
        }

        // Old emails that nobody opened are not requests of today.
        $since = $on && Setting::support()['mailbox_on'] !== '1' ? ['mailbox_since' => today()->toDateString()] : [];
        Setting::put([...$data, 'mailbox_on' => $on ? '1' : '0', ...$since]);
        Cache::forget('support.mailbox');

        return $this->done('Mailbox saved.');
    }

    public function testMailbox(SupportMailbox $mailbox): RedirectResponse
    {
        if (! Setting::support()['imap_host']) {
            throw ValidationException::withMessages(['mailbox' => 'Save the mailbox first.']);
        }

        try {
            $count = $mailbox->test();
        } catch (Throwable $e) {
            throw ValidationException::withMessages(['mailbox' => 'The mailbox did not open: '.Str::limit($e->getPrevious()?->getMessage() ?: $e->getMessage(), 300)]);
        }

        return $this->done("It works. There are {$count} emails in the mailbox.");
    }

    public function storePolicy(Request $request): RedirectResponse
    {
        SlaPolicy::create($this->policy($request));

        return $this->done('Answer times added. Choose them in a contract.');
    }

    public function updatePolicy(Request $request, SlaPolicy $policy): RedirectResponse
    {
        $policy->update($this->policy($request));

        return $this->done('Answer times saved. Open tickets keep what was promised.');
    }

    public function destroyPolicy(SlaPolicy $policy): RedirectResponse
    {
        abort_if($policy->is_default, 422, 'The standard times have to stay.');
        abort_if($policy->contracts()->exists(), 422, 'A contract uses these times.');
        $policy->delete();

        return $this->done('Answer times deleted.');
    }

    public function storeReply(Request $request): RedirectResponse
    {
        TicketReply::create($this->reply($request));

        return $this->done('Answer added.');
    }

    public function updateReply(Request $request, TicketReply $reply): RedirectResponse
    {
        $reply->update($this->reply($request));

        return $this->done('Answer saved.');
    }

    public function destroyReply(TicketReply $reply): RedirectResponse
    {
        $reply->delete();

        return $this->done('Answer deleted.');
    }

    private function reply(Request $request): array
    {
        return $request->validate(['title' => ['required', 'string', 'max:255'], 'body' => ['required', 'string', 'max:10000']]);
    }

    /** The form asks for hours; minutes are kept. */
    private function policy(Request $request): array
    {
        $rules = ['name' => ['required', 'string', 'max:255']];

        foreach (Ticket::PRIORITIES as $p) {
            $rules["{$p}_answer"] = ['required', 'numeric', 'between:0.25,1000'];
            $rules["{$p}_solution"] = ['required', 'numeric', 'max:2000', "gte:{$p}_answer"];
        }

        $data = $request->validate($rules, ['*.gte' => 'The solution cannot be due before the answer.']);

        return ['name' => $data['name'], 'times' => collect(Ticket::PRIORITIES)->mapWithKeys(fn ($p) => [$p => [(int) round($data["{$p}_answer"] * 60), (int) round($data["{$p}_solution"] * 60)]])->all()];
    }

    private function month(Request $request): CarbonImmutable
    {
        $month = $request->validate(['month' => ['nullable', 'date_format:Y-m']])['month'] ?? now()->format('Y-m');

        return CarbonImmutable::createFromFormat('!Y-m', $month);
    }

    /** Tickets that came in during the month. */
    private function tickets(CarbonImmutable $month)
    {
        return Ticket::where('status', '!=', 'spam')->whereNull('merged_into_id')->whereBetween('created_at', [$month, $month->endOfMonth()]);
    }

    /** @return array<string, int|float|null> */
    private function numbers(Collection $tickets, Collection $times, WorkClock $clock): array
    {
        $share = fn (Collection $list) => $list->isEmpty() ? null : (int) round($list->filter()->count() / $list->count() * 100);
        $decided = fn (string $method) => $tickets->map->$method()->reject(fn ($v) => $v === null);
        $answered = $tickets->whereNotNull('first_response_at');
        $solved = $tickets->whereNotNull('resolved_at');
        $rated = $tickets->whereNotNull('rating');

        return [
            'count' => $tickets->count(), 'solved' => $solved->count(), 'open' => $tickets->filter(fn ($t) => in_array($t->status, [...Ticket::OPEN, 'waiting'], true))->count(),
            'answer' => $answered->isEmpty() ? null : (int) round($answered->avg(fn ($t) => $clock->between($t->created_at, $t->first_response_at))),
            // Without the time in which the client had to answer.
            'solution' => $solved->isEmpty() ? null : (int) round($solved->avg(fn ($t) => max(0, $clock->between($t->created_at, $t->resolved_at) - $t->paused_minutes))),
            'answer_ok' => $share($decided('answeredInTime')), 'solution_ok' => $share($decided('solvedInTime')),
            'minutes' => (int) $times->sum('minutes'), 'stars' => $rated->isEmpty() ? null : round($rated->avg('rating'), 1), 'rated' => $rated->count(),
        ];
    }
}
