<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Project;
use App\Models\Setting;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\TicketReply;
use App\Models\TicketTime;
use App\Models\User;
use App\Services\TicketService;
use App\Support\Csv;
use App\Support\SupportHours;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** What clients need from support. Everybody sees the tickets they were given; the support team sees all. */
class TicketController extends Controller
{
    public function __construct(private TicketService $tickets) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $all = $user->can('support.manage');
        [$query, $filter] = $this->filtered($request);
        $queues = $all ? Ticket::QUEUES : ['open', 'mine', 'overdue', 'done', 'all'];

        return Inertia::render('office/support/index', [
            'tickets' => $query->with('client:id,name', 'assignee:id,name')->paginate(30)->withQueryString()->through(self::row(...)),
            'filter' => $filter, 'manage' => $all,
            'queues' => array_map(fn ($q) => ['id' => $q, 'count' => in_array($q, ['done', 'all', 'spam'], true) ? null : Ticket::visibleTo($user)->inQueue($q, $user)->count()], $queues),
            'kinds' => Ticket::KINDS, 'priorities' => Ticket::PRIORITIES, 'channels' => ['phone', 'whatsapp', 'visit', 'email'],
            'users' => $this->staff(), 'clients' => $all ? Client::orderBy('name')->get(['id', 'name']) : [],
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        return Csv::download('tickets-'.today()->toDateString(), self::CSV, $this->filtered($request)[0]->with('client:id,name', 'assignee:id,name')->withSum('times', 'minutes')->reorder('id')->lazy(500)->map(self::line(...)));
    }

    /** For clients who called, wrote on WhatsApp or came to the office. */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'client_id' => ['nullable', 'exists:clients,id'], 'name' => ['nullable', 'required_without:client_id', 'string', 'max:255'], 'email' => ['nullable', 'email', 'max:255'], 'phone' => ['nullable', 'string', 'max:40'],
            'subject' => ['required', 'string', 'max:255'], 'body' => ['required', 'string', 'max:20000'], 'channel' => ['required', Rule::in(Ticket::CHANNELS)], 'kind' => ['required', Rule::in(Ticket::KINDS)],
            'priority' => ['required', Rule::in(Ticket::PRIORITIES)], 'assignee_id' => ['nullable', $this->staffRule()], ...$this->files(),
        ], ['name.required_without' => 'Choose a client, or write who asked.']);

        if ($client = Client::find($data['client_id'] ?? null)) {
            $data = [...$data, 'name' => $data['name'] ?? $client->name, 'email' => $data['email'] ?? $client->email, 'phone' => $data['phone'] ?? $client->phone];
        }

        $body = $data['body'];
        unset($data['body'], $data['files']);
        $ticket = $this->tickets->open($data, $body, $request->file('files') ?? [], $request->user());

        return $this->done("Ticket {$ticket->number} is open.", $ticket->url());
    }

    public function show(Request $request, Ticket $ticket): Response|RedirectResponse
    {
        $user = $request->user();
        $this->see($ticket);

        if ($ticket->merged_into_id) {
            return redirect($ticket->mergedInto->url());
        }

        $manage = $user->can('support.manage');
        $ticket->messages()->where('from_client', true)->whereNull('read_at')->update(['read_at' => now()]);
        $ticket->load('client:id,name', 'contract:id,number,title,included_minutes,carry_over,starts_on,ends_on', 'project:id,name', 'assignee:id,name', 'user:id,name', 'contact:id,name,position', 'watchers:id,name', 'task:id,project_id,number,title,status', 'task.project:id,key,name');

        return Inertia::render('office/support/show', [
            'ticket' => [...$ticket->toArray(), 'clock' => $ticket->clock(), 'link' => $ticket->publicUrl()],
            'messages' => $ticket->messages()->with('user:id,name', 'attachments')->orderBy('id')->get(),
            'times' => $ticket->times()->with('user:id,name')->latest('worked_on')->latest('id')->get(),
            'activities' => $ticket->activities()->with('user:id,name')->latest('id')->limit(100)->get(),
            'hours' => $ticket->contract?->included_minutes ? SupportHours::month($ticket->contract) : null,
            'manage' => $manage, 'canMail' => Setting::canSendMail(), 'follows' => $ticket->watchers->contains('id', $user->id),
            'priorities' => Ticket::PRIORITIES, 'kinds' => Ticket::KINDS, 'taskKinds' => Task::KINDS, 'users' => $this->staff(), 'replies' => TicketReply::orderBy('title')->get(['id', 'title', 'body']),
            'projects' => Project::visibleTo($user)->whereNotIn('status', ['archived', 'completed'])->where('is_template', false)->orderBy('name')->get(['id', 'name', 'client_id']),
            'clients' => $manage ? Client::orderBy('name')->get(['id', 'name']) : [],
            'contracts' => $manage && $ticket->client ? $ticket->client->contracts()->running()->get(['id', 'number', 'title'])->map(fn ($c) => ['id' => $c->id, 'name' => "{$c->number}, {$c->title}"]) : [],
            'contacts' => $manage && $ticket->client ? $ticket->client->contacts()->orderBy('name')->get(['id', 'name']) : [],
            'others' => $manage ? $this->others($ticket) : [],
        ]);
    }

    public function reply(Request $request, Ticket $ticket): RedirectResponse
    {
        $this->see($ticket);
        $data = $request->validate(['body' => ['required', 'string', 'max:20000'], 'internal' => ['boolean'], 'next' => ['nullable', Rule::in(['open', 'waiting', 'resolved'])], ...$this->files()]);
        $internal = (bool) ($data['internal'] ?? false);
        $this->tickets->reply($ticket, $request->user(), $data['body'], $internal, $data['next'] ?? 'waiting', $request->file('files') ?? []);

        return $this->done($internal ? 'Note added. The client does not see it.' : ($ticket->email && Setting::canSendMail() ? 'Answer sent.' : 'Answer saved. Send the client the link of the ticket.'));
    }

    public function status(Request $request, Ticket $ticket): RedirectResponse
    {
        $this->see($ticket);
        $status = $request->validate(['status' => ['required', Rule::in(['open', 'waiting', 'resolved', 'closed', 'spam'])]])['status'];
        abort_if($status === 'spam' && $request->user()->cannot('support.manage'), 403);
        $this->tickets->status($ticket, $status);

        return $this->done('Ticket updated.');
    }

    public function update(Request $request, Ticket $ticket): RedirectResponse
    {
        $this->see($ticket);
        $rules = ['subject' => ['required', 'string', 'max:255'], 'kind' => ['required', Rule::in(Ticket::KINDS)], 'priority' => ['required', Rule::in(Ticket::PRIORITIES)]];

        if ($request->user()->can('support.manage')) {
            $rules += [
                'client_id' => ['nullable', 'exists:clients,id'], 'contact_id' => ['nullable', 'exists:contacts,id'], 'contract_id' => ['nullable', 'exists:contracts,id'], 'project_id' => ['nullable', 'exists:projects,id'],
                'name' => ['required', 'string', 'max:255'], 'email' => ['nullable', 'email', 'max:255'], 'phone' => ['nullable', 'string', 'max:40'],
            ];
        }

        // The page has more than one form, so only what was sent is checked and changed.
        $this->tickets->update($ticket, $request->validate(array_intersect_key($rules, $request->all())));

        return $this->done('Ticket updated.');
    }

    public function assign(Request $request, Ticket $ticket): RedirectResponse
    {
        $id = $request->validate(['assignee_id' => ['nullable', $this->staffRule()]])['assignee_id'] ?? null;
        $this->tickets->assign($ticket, $id ? User::find($id) : null, $request->user());

        return $this->done('Ticket updated.');
    }

    /** Follow, or stop following. The support team also adds colleagues. */
    public function watch(Request $request, Ticket $ticket): RedirectResponse
    {
        $this->see($ticket);
        $data = $request->validate(['user_ids' => ['sometimes', 'array'], 'user_ids.*' => [$this->staffRule()]]);

        if (array_key_exists('user_ids', $data)) {
            abort_unless($request->user()->can('support.manage'), 403);
            $ticket->watchers()->sync($data['user_ids']);
        } else {
            $ticket->watchers()->toggle($request->user()->id);
        }

        return Ticket::visibleTo($request->user())->whereKey($ticket->id)->exists() ? $this->done('Ticket updated.') : $this->done('You no longer follow this ticket.', '/office/support');
    }

    public function merge(Request $request, Ticket $ticket): RedirectResponse
    {
        $into = Ticket::findOrFail($request->validate(['into_id' => ['required', 'exists:tickets,id']], ['into_id.required' => 'Choose the ticket that stays.'])['into_id']);
        $this->tickets->merge($ticket, $into, $request->user());

        return $this->done("The messages are now in {$into->number}.", $into->url());
    }

    public function task(Request $request, Ticket $ticket): RedirectResponse
    {
        $this->see($ticket);
        $data = $request->validate(['project_id' => ['required', 'exists:projects,id'], 'title' => ['required', 'string', 'max:255'], 'description' => ['nullable', 'string', 'max:20000'], 'kind' => ['required', Rule::in(Task::KINDS)], 'priority' => ['required', Rule::in(Task::PRIORITIES)], 'assignee_id' => ['nullable', $this->activeUser()], 'due_on' => ['nullable', 'date']]);
        $project = Project::findOrFail($data['project_id']);
        $this->authorize('contribute', $project);

        if (isset($data['assignee_id']) && ! User::find($data['assignee_id'])->can('view', $project)) {
            throw ValidationException::withMessages(['assignee_id' => 'This person is not in the project.']);
        }

        unset($data['project_id']);
        $task = $this->tickets->task($ticket, $project, $data, $request->user());

        return $this->done("Task {$project->key}-{$task->number} created.");
    }

    public function logTime(Request $request, Ticket $ticket): RedirectResponse
    {
        $this->see($ticket);
        $data = $request->validate(['minutes' => ['required', 'integer', 'between:1,1440'], 'worked_on' => ['required', 'date', 'before_or_equal:today', 'after:-1 year'], 'note' => ['nullable', 'string', 'max:500'], 'covered' => ['boolean']]);
        $this->tickets->logTime($ticket->load('contract.client'), $request->user(), [...$data, 'covered' => (bool) ($data['covered'] ?? true)]);

        return $this->done('Time saved.');
    }

    public function removeTime(Request $request, Ticket $ticket, TicketTime $time): RedirectResponse
    {
        abort_unless($time->ticket_id === $ticket->id, 404);
        abort_unless($time->user_id === $request->user()->id || $request->user()->can('support.manage'), 403);
        $this->see($ticket);
        $time->delete();

        return $this->done('Time removed.');
    }

    public function destroy(Ticket $ticket): RedirectResponse
    {
        abort_unless($ticket->status === 'spam', 422, 'Only spam can be deleted.');
        $this->tickets->remove($ticket);

        return $this->done('Deleted.', '/office/support?queue=spam');
    }

    /** The short list on the page of a client or a contract. Null for people who have nothing to see there. */
    public static function panel(HasMany $tickets, User $user): ?Collection
    {
        $list = $tickets->visibleTo($user)->where('status', '!=', 'spam')->whereNull('merged_into_id')->with('assignee:id,name', 'client:id,name')->latest('id')->limit(10)->get()->map(self::row(...));

        return $list->isEmpty() && ! $user->can('support.manage') ? null : $list;
    }

    public static function row(Ticket $t): array
    {
        return [
            ...$t->only('id', 'number', 'subject', 'name', 'kind', 'priority', 'channel', 'status', 'rating'), 'client' => $t->client?->only('id', 'name'), 'assignee' => $t->assignee?->only('id', 'name'),
            'last_message_at' => $t->last_message_at?->toIso8601String(), 'clock' => $t->clock(),
        ];
    }

    public const CSV = ['Number', 'Subject', 'Client', 'Name', 'Email', 'Kind', 'Priority', 'Channel', 'Status', 'Responsible', 'Opened', 'First answer', 'Answer in time', 'Solved', 'Solved in time', 'Minutes worked', 'Stars', 'Comment'];

    public static function line(Ticket $t): array
    {
        $yes = fn (?bool $v) => $v === null ? '' : ($v ? 'yes' : 'no');

        return [
            $t->number, $t->subject, $t->client?->name, $t->name, $t->email, $t->kind, $t->priority, $t->channel, $t->status, $t->assignee?->name, $t->created_at->toDateTimeString(), $t->first_response_at?->toDateTimeString(), $yes($t->answeredInTime()),
            $t->resolved_at?->toDateTimeString(), $yes($t->solvedInTime()), (int) $t->times_sum_minutes, $t->rating, $t->rating_note,
        ];
    }

    /** @return array{0: Builder<Ticket>, 1: array<string, mixed>} */
    private function filtered(Request $request): array
    {
        $user = $request->user();
        $filter = $request->validate(['queue' => ['nullable', Rule::in(Ticket::QUEUES)], 'priority' => ['nullable', Rule::in(Ticket::PRIORITIES)], 'client' => ['nullable', 'integer'], 'assignee' => ['nullable', 'integer'], 'search' => ['nullable', 'string', 'max:100']]);
        $filter = ['queue' => $filter['queue'] ?? 'open', 'priority' => $filter['priority'] ?? null, 'client' => $filter['client'] ?? null, 'assignee' => $filter['assignee'] ?? null, 'search' => $filter['search'] ?? null];
        $like = '%'.addcslashes((string) $filter['search'], '%_\\').'%';
        $query = Ticket::visibleTo($user)->inQueue($filter['queue'], $user)
            ->when($filter['priority'], fn ($q, $p) => $q->where('priority', $p))->when($filter['client'], fn ($q, $c) => $q->where('client_id', $c))->when($filter['assignee'], fn ($q, $a) => $q->where('assignee_id', $a))
            ->when($filter['search'], fn ($q) => $q->where(fn ($q) => $q->where('number', 'like', $like)->orWhere('subject', 'like', $like)->orWhere('name', 'like', $like)->orWhere('email', 'like', $like)->orWhereHas('client', fn ($c) => $c->where('name', 'like', $like))));

        // What has to be done next stands on top; finished ones by their last message.
        in_array($filter['queue'], ['done', 'spam', 'all'], true) ? $query->latest('last_message_at') : $query->orderByRaw("status = 'waiting'")->orderByRaw('CASE WHEN first_response_at IS NULL THEN LEAST(respond_by, resolve_by) ELSE resolve_by END');

        return [$query, $filter];
    }

    private function see(Ticket $ticket): void
    {
        abort_unless(Ticket::visibleTo(request()->user())->whereKey($ticket->id)->exists(), 403);
    }

    /** Other tickets of the same client, for putting two together. */
    private function others(Ticket $ticket): Collection
    {
        if (! $ticket->client_id && ! $ticket->email) {
            return collect();
        }

        return Ticket::whereKeyNot($ticket->id)->whereNull('merged_into_id')->where('status', '!=', 'spam')
            ->where(fn ($q) => $q->when($ticket->client_id, fn ($q, $c) => $q->orWhere('client_id', $c))->when($ticket->email, fn ($q, $e) => $q->orWhere('email', $e)))
            ->latest('id')->limit(50)->get(['id', 'number', 'subject', 'status'])->map(fn ($t) => [...$t->only('id', 'status'), 'name' => "{$t->number}, {$t->subject}"]);
    }

    private function staff(): Collection
    {
        return User::active()->permission('open.support')->orderBy('name')->get(['id', 'name'])->map->only('id', 'name')->values();
    }

    /** A ticket can only go to somebody who may open it. */
    private function staffRule(): \Closure
    {
        return fn (string $field, mixed $value, \Closure $fail) => User::active()->find($value)?->can('open.support') || $fail('This person cannot open tickets.');
    }

    private function files(): array
    {
        return ['files' => ['nullable', 'array', 'max:10'], 'files.*' => ['file', 'max:'.config('office.max_upload_kb')]];
    }
}
