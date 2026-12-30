<?php

namespace App\Services;

use App\Http\Controllers\Office\AttachmentController;
use App\Jobs\SendTicketMail;
use App\Models\Client;
use App\Models\Contact;
use App\Models\Contract;
use App\Models\Project;
use App\Models\Setting;
use App\Models\SlaPolicy;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use App\Notifications\OfficeNotification;
use App\Support\Mentions;
use App\Support\SupportHours;
use App\Support\WorkClock;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** The life of a ticket: how it comes in, answers, the clock of the promise, work on it and the end. */
class TicketService
{
    public function __construct(private TaskService $tasks, private ContractService $contracts) {}

    /**
     * @param  array<string, mixed>  $data  ticket columns
     * @param  list<UploadedFile>  $files
     */
    public function open(array $data, string $body, array $files = [], ?User $by = null, ?string $messageId = null, bool $quiet = false): Ticket
    {
        $data['email'] = isset($data['email']) ? Str::lower(trim($data['email'])) : null;
        $data = [...$this->sender($data), ...array_filter($data, fn ($v) => $v !== null)];

        $ticket = DB::transaction(function () use ($data, $body, $files, $by, $messageId) {
            $priority = $data['priority'] ?? 'medium';
            [$respond, $resolve] = SlaPolicy::minutes(isset($data['contract_id']) ? Contract::with('slaPolicy')->find($data['contract_id']) : null, $priority);
            $ticket = new Ticket([
                'status' => isset($data['assignee_id']) ? 'open' : 'new', ...$data, 'priority' => $priority, 'number' => Ticket::nextNumber(), 'token' => Str::lower(Str::random(40)), 'user_id' => $by?->id,
                'respond_minutes' => $respond, 'resolve_minutes' => $resolve, 'last_message_at' => now(), 'created_at' => now(),
            ]);
            $this->plan($ticket);
            $ticket->save();
            $this->write($ticket, ['from_client' => true, 'name' => $ticket->name, 'email' => $ticket->email, 'body' => $body, 'message_id' => $messageId], $files);
            $ticket->record($by ? "opened it for {$ticket->name}" : "came in by {$ticket->channel}");

            return $ticket;
        }, 3);

        if ($quiet || $ticket->status === 'spam') {
            return $ticket;
        }

        // The client gets the number and the link, also when somebody of the office typed the ticket in.
        $this->mail($ticket);
        $people = $ticket->assignee_id ? User::active()->whereKey($ticket->assignee_id)->get() : $this->team();
        $this->tell($people, $ticket, $ticket->assignee_id ? 'Ticket assigned to you' : 'New ticket', "{$ticket->number}, {$ticket->name}: {$ticket->subject}", $by, mail: true);

        return $ticket;
    }

    /** What a client wrote, on the page or by email. A ticket that was finished opens again. */
    public function answered(Ticket $ticket, string $body, array $files = [], ?string $name = null, ?string $email = null, ?string $messageId = null): TicketMessage
    {
        [$message, $again] = DB::transaction(function () use ($ticket, $body, $files, $name, $email, $messageId) {
            $locked = Ticket::lockForUpdate()->findOrFail($ticket->id);
            $message = $this->write($locked, ['from_client' => true, 'name' => $name ?? $locked->name, 'email' => $email ?? $locked->email, 'body' => $body, 'message_id' => $messageId], $files);
            $again = in_array($locked->status, ['resolved', 'closed'], true);

            if (! $locked->isOpen() && $locked->status !== 'spam') {
                $this->move($locked, $locked->assignee_id ? 'open' : 'new');
                $again && $locked->record('the client opened it again');
            }

            $locked->update(['last_message_at' => now()]);

            return [$message, $again];
        });
        $ticket->refresh();

        if ($ticket->status !== 'spam') {
            $this->tell($this->people($ticket), $ticket, $again ? 'A client opened a ticket again' : 'A client answered', "{$ticket->number}, {$message->name}: ".Str::limit($body, 120), mail: true);
        }

        return $message;
    }

    /**
     * An answer to the client, or a note that only the office sees.
     *
     * @param  list<UploadedFile>  $files
     */
    public function reply(Ticket $ticket, User $by, string $body, bool $internal, string $next, array $files = []): TicketMessage
    {
        $message = DB::transaction(function () use ($ticket, $by, $body, $internal, $next, $files) {
            $locked = $this->lock($ticket);
            $message = $this->write($locked, ['user_id' => $by->id, 'internal' => $internal, 'body' => $body], $files);

            if ($internal) {
                return $message;
            }

            $locked->first_response_at ??= now();
            $locked->last_message_at = now();
            $locked->assignee_id ??= $by->id;
            $locked->save();
            $this->move($locked, $next);

            return $message;
        });
        $ticket->refresh();

        if (! $internal) {
            $this->mail($ticket, $message);
        }

        $named = Mentions::in($body, User::active()->permission('open.support')->get(['id', 'name']))->where('id', '!=', $by->id);

        if ($internal && $named->isNotEmpty()) {
            // Whoever is asked has to be able to open the ticket.
            $ticket->watchers()->syncWithoutDetaching($named->pluck('id')->all());
            $this->tell($named, $ticket, "{$by->name} mentioned you", "{$ticket->number}: ".Str::limit($body, 120), $by, mail: true);
        }

        $this->tell($this->people($ticket, false)->whereNotIn('id', $internal ? $named->pluck('id') : []), $ticket, $internal ? 'New note on a ticket' : 'A ticket was answered', "{$ticket->number}, {$by->name}: ".Str::limit($body, 120), $by);

        return $message;
    }

    public function status(Ticket $ticket, string $status): void
    {
        DB::transaction(function () use ($ticket, $status) {
            $locked = $this->lock($ticket);
            $this->move($locked, $status);
        });
        $ticket->refresh();
    }

    /** The client says that everything works. */
    public function solved(Ticket $ticket): void
    {
        DB::transaction(function () use ($ticket) {
            $locked = Ticket::lockForUpdate()->findOrFail($ticket->id);
            abort_unless(in_array($locked->status, [...Ticket::OPEN, 'waiting'], true), 422, 'This request is finished already.');
            $this->move($locked, 'resolved');
            $locked->record('the client said that it is solved');
        });
        $ticket->refresh();
        $this->tell($this->people($ticket), $ticket, 'A client marked a ticket as solved', "{$ticket->number}, {$ticket->subject}");
    }

    public function rate(Ticket $ticket, int $stars, ?string $note): void
    {
        $done = Ticket::whereKey($ticket->id)->whereIn('status', ['resolved', 'closed'])->whereNull('rating')->update(['rating' => $stars, 'rating_note' => $note, 'rated_at' => now()]);

        if (! $done) {
            throw ValidationException::withMessages(['rating' => 'This request cannot be rated now.']);
        }

        $ticket->refresh();
        $ticket->record("the client gave {$stars} of 5 stars");
        $this->tell($stars <= 2 ? $this->people($ticket)->merge($this->team())->unique('id') : $this->people($ticket), $ticket, "{$stars} of 5 stars from a client", trim("{$ticket->number}, {$ticket->name}. {$note}"), mail: $stars <= 2);
    }

    /** @param array<string, mixed> $data */
    public function update(Ticket $ticket, array $data): void
    {
        DB::transaction(function () use ($ticket, $data) {
            $locked = $this->lock($ticket);
            $locked->fill($data);

            // Another client brings another contract and other people.
            if ($locked->isDirty('client_id')) {
                $locked->fill(['contract_id' => $data['contract_id'] ?? $this->contractOf($locked->client_id)?->id]);
            }

            foreach (['contract_id' => Contract::class, 'project_id' => Project::class, 'contact_id' => Contact::class] as $field => $model) {
                if ($locked->$field && $model::whereKey($locked->$field)->value('client_id') !== $locked->client_id) {
                    $locked->$field = null;
                }
            }

            if ($locked->isDirty('priority', 'contract_id')) {
                [$respond, $resolve] = SlaPolicy::minutes($locked->contract_id ? Contract::with('slaPolicy')->find($locked->contract_id) : null, $locked->priority);
                $locked->fill(['respond_minutes' => $respond, 'resolve_minutes' => $resolve]);
                $this->plan($locked);
                // A promise that moved into the future may be missed, and told, once more.
                $locked->respond_by->isFuture() && $locked->respond_alert = 0;
                $locked->resolve_by->isFuture() && $locked->resolve_alert = 0;
            }

            $changed = array_intersect(array_keys($locked->getDirty()), array_keys($data));
            $locked->save();

            if ($changed) {
                $locked->record('changed '.implode(', ', array_map(fn ($c) => str_replace(['_id', '_'], ['', ' '], $c), $changed)));
            }
        });
        $ticket->refresh();
    }

    public function assign(Ticket $ticket, ?User $to, User $by): void
    {
        DB::transaction(function () use ($ticket, $to) {
            $locked = $this->lock($ticket);
            $locked->update(['assignee_id' => $to?->id, ...($locked->isOpen() ? ['status' => $to ? 'open' : 'new'] : [])]);
            $locked->record($to ? "gave it to {$to->name}" : 'took it back to the list');
        });
        $ticket->refresh();
        $to && $this->tell(collect([$to]), $ticket, 'Ticket assigned to you', "{$ticket->number}: {$ticket->subject}", $by, mail: true);
    }

    /** Two tickets about the same thing become one. Only for the same client, because the client reads all of it. */
    public function merge(Ticket $from, Ticket $into, User $by): void
    {
        DB::transaction(function () use ($from, $into) {
            [$a, $b] = [Ticket::lockForUpdate()->findOrFail($from->id), Ticket::lockForUpdate()->findOrFail($into->id)];
            $same = ($a->client_id && $a->client_id === $b->client_id) || ($a->email && $a->email === $b->email);

            if ($a->id === $b->id || $a->merged_into_id || $b->merged_into_id || $b->status === 'spam' || ! $same) {
                throw ValidationException::withMessages(['number' => 'Choose another ticket of the same client.']);
            }

            foreach (['messages', 'times'] as $list) {
                $a->$list()->update(['ticket_id' => $b->id]);
            }

            $b->watchers()->syncWithoutDetaching([...$a->watchers()->pluck('users.id'), ...array_filter([$a->assignee_id])]);
            Ticket::where('merged_into_id', $a->id)->update(['merged_into_id' => $b->id]);
            $b->update(['task_id' => $b->task_id ?? $a->task_id, 'last_message_at' => max($a->last_message_at, $b->last_message_at)]);
            $this->move($a, 'closed');
            $a->update(['merged_into_id' => $b->id, 'resolved_at' => null]);
            $a->record("put it together with {$b->number}");
            $b->record("took over {$a->number}, {$a->subject}");
        });
        $this->tell($this->people($into->refresh(), false), $into, 'Tickets were put together', "{$from->number} is now part of {$into->number}", $by);
    }

    /** Work for the developers. Whoever has the ticket hears when the task is finished. */
    public function task(Ticket $ticket, Project $project, array $data, User $by): Task
    {
        abort_if($ticket->task_id !== null, 422, 'There is a task for this ticket already.');

        return DB::transaction(function () use ($ticket, $project, $data, $by) {
            $task = $this->tasks->create($project, $data, $by->id);
            $ticket->update(['task_id' => $task->id]);
            $ticket->record("made the task {$this->tasks->code($task)}");

            return $task;
        });
    }

    /** Called when a task is finished. */
    public function taskDone(Task $task): void
    {
        foreach (Ticket::where('task_id', $task->id)->whereIn('status', [...Ticket::OPEN, 'waiting'])->get() as $ticket) {
            $ticket->record("the task is finished: {$task->title}");
            $this->tell($this->people($ticket), $ticket, 'The task of a ticket is finished', "{$ticket->number}: {$ticket->subject}. You can tell the client.", auth()->user(), mail: true);
        }
    }

    /** @param array{minutes: int, worked_on: string, note: ?string, covered: bool} $data */
    public function logTime(Ticket $ticket, User $by, array $data): void
    {
        $contract = $ticket->contract;
        $day = CarbonImmutable::parse($data['worked_on']);
        $before = $contract?->included_minutes ? SupportHours::month($contract, $day) : null;
        $ticket->times()->create([...$data, 'user_id' => $by->id, 'contract_id' => $contract?->id]);

        if (! $before) {
            return;
        }

        $after = SupportHours::month($contract, $day);
        $free = max(1, $after['included'] + $after['carried']);

        foreach ([100, 80] as $step) {
            if ($step * $free > $before['used'] * 100 && $step * $free <= $after['used'] * 100) {
                $text = "{$contract->number}, {$contract->client->name}: ".round($after['used'] / 60, 1).' of '.round($free / 60, 1)." hours in {$day->format('F')}.";
                Notification::send($this->contracts->team($contract)->merge($this->team())->unique('id'), new OfficeNotification($step === 100 ? 'The support hours of a contract are used up' : '80% of the support hours are used', $text, $contract->approvalUrl(), mail: true));

                break;
            }
        }
    }

    /** Every minute: warnings before a promise is missed, a notice when it was, and closing what is solved. */
    public function tick(): void
    {
        $clock = WorkClock::make();

        foreach (Ticket::whereIn('status', Ticket::OPEN)->where(fn ($q) => $q->where('resolve_alert', '<', 2)->orWhere(fn ($q) => $q->whereNull('first_response_at')->where('respond_alert', '<', 2)))->with('assignee')->get() as $ticket) {
            foreach (['respond' => 'answer', 'resolve' => 'solution'] as $promise => $word) {
                if (($promise === 'respond' && $ticket->first_response_at) || $ticket->{"{$promise}_alert"} === 2) {
                    continue;
                }

                $by = $ticket->{"{$promise}_by"};
                $level = $by->isPast() ? 2 : ($clock->between(now(), $by) <= $ticket->{"{$promise}_minutes"} * 0.25 ? 1 : 0);

                // The condition in the query stops a second server or a second run from telling it again.
                if ($level > $ticket->{"{$promise}_alert"} && Ticket::whereKey($ticket->id)->where("{$promise}_alert", '<', $level)->update(["{$promise}_alert" => $level])) {
                    $people = $level === 2 || ! $ticket->assignee_id ? $this->people($ticket)->merge($this->team())->unique('id') : $this->people($ticket);
                    $this->tell($people, $ticket, $level === 2 ? "The {$word} of a ticket is late" : "The {$word} of a ticket is due soon", "{$ticket->number}, {$ticket->name}: {$ticket->subject}. ".($level === 2 ? 'It was' : 'It is')." due {$by->format('j M, H:i')}.", mail: $level === 2);
                }
            }
        }

        $days = (int) Setting::support()['support_close_days'];

        foreach (Ticket::where('status', 'resolved')->where('resolved_at', '<', now()->subDays($days))->get() as $ticket) {
            if ($clock->addDays($ticket->resolved_at, $days)->isPast()) {
                $this->status($ticket, 'closed');
            }
        }

        foreach (Ticket::where('status', 'spam')->where('updated_at', '<', now()->subDays(30))->get() as $ticket) {
            $this->remove($ticket);
        }
    }

    /** Only for what never was a request, such as spam. */
    public function remove(Ticket $ticket): void
    {
        DB::transaction(function () use ($ticket) {
            foreach ($ticket->messages()->get() as $message) {
                AttachmentController::purge($message);
            }

            $ticket->activities()->delete();
            $ticket->delete();
        });
    }

    /** @return Collection<int, User> everybody who looks after support */
    public function team(): Collection
    {
        return User::active()->permission('support.manage')->get();
    }

    /** The contract that covers support for a client today. One with included hours goes first. */
    public function contractOf(?int $clientId): ?Contract
    {
        return $clientId ? Contract::running()->where('client_id', $clientId)->whereDate('starts_on', '<=', today())->whereIn('type', ['service', 'maintenance', 'retainer', 'licence'])->orderByDesc('included_minutes')->latest('id')->first() : null;
    }

    /** Addresses that may write in this ticket by email. */
    public function mayWrite(Ticket $ticket, string $email): bool
    {
        return $ticket->email === $email || $ticket->messages()->where('from_client', true)->where('email', $email)->exists()
            || ($ticket->client_id && (Client::whereKey($ticket->client_id)->where('email', $email)->exists() || Contact::where('client_id', $ticket->client_id)->where('email', $email)->exists()));
    }

    /** @return Collection<int, User> whoever has it and whoever follows it, or the whole team while nobody has it */
    private function people(Ticket $ticket, bool $orTeam = true): Collection
    {
        $people = User::active()->where(fn ($q) => $q->whereKey($ticket->assignee_id)->orWhereIn('id', DB::table('ticket_watchers')->where('ticket_id', $ticket->id)->select('user_id')))->get();

        return $orTeam && ! $people->contains('id', $ticket->assignee_id) ? $people->merge($this->team())->unique('id') : $people;
    }

    private function tell(Collection $people, Ticket $ticket, string $title, string $body, ?User $by = null, bool $mail = false): void
    {
        Notification::send($people->where('id', '!=', $by?->id), new OfficeNotification($title, $body, $ticket->url(), mail: $mail));
    }

    private function mail(Ticket $ticket, ?TicketMessage $message = null): void
    {
        if ($ticket->email && Setting::canSendMail()) {
            SendTicketMail::dispatch($ticket->id, $message?->id)->afterCommit();
        }
    }

    /** @param list<UploadedFile> $files */
    private function write(Ticket $ticket, array $data, array $files): TicketMessage
    {
        $message = $ticket->messages()->create($data);

        foreach ($files as $file) {
            $message->attach($file, $data['user_id'] ?? null);
        }

        return $message;
    }

    private function lock(Ticket $ticket): Ticket
    {
        $locked = Ticket::lockForUpdate()->findOrFail($ticket->id);
        abort_if($locked->merged_into_id !== null, 422, 'This ticket is part of another one now.');

        return $locked;
    }

    private function move(Ticket $ticket, string $status): void
    {
        if ($status === $ticket->status) {
            return;
        }

        $clock = WorkClock::make();
        $was = $ticket->status;

        // First the time in which nobody here had to do anything is added to the promise.
        if ($ticket->paused_at) {
            $ticket->paused_minutes += $clock->between($ticket->paused_at, now());
            $ticket->paused_at = null;
            $this->plan($ticket, $clock);
        }

        $paused = in_array($status, Ticket::PAUSED, true);
        $done = in_array($status, ['resolved', 'closed'], true);
        $ticket->fill([
            'status' => $status, 'paused_at' => $paused || $status === 'spam' ? now() : null,
            'resolved_at' => $done ? ($ticket->resolved_at ?? now()) : null, 'closed_at' => $status === 'closed' ? now() : null,
            // Another round of work can be rated again.
            ...($done ? [] : ['rating' => null, 'rating_note' => null, 'rated_at' => null]),
        ])->save();

        if (! ($was === 'new' && $status === 'open')) {
            $ticket->record("moved it to {$status}");
        }
    }

    private function plan(Ticket $ticket, ?WorkClock $clock = null): void
    {
        $clock ??= WorkClock::make();
        $ticket->respond_by = $clock->add($ticket->created_at, $ticket->respond_minutes);
        $ticket->resolve_by = $clock->add($ticket->created_at, $ticket->resolve_minutes + $ticket->paused_minutes);
    }

    /** Finds the client by the address. An address that two clients share says nothing. */
    private function sender(array $data): array
    {
        if (isset($data['client_id']) || empty($data['email'])) {
            return isset($data['client_id']) ? ['contract_id' => $this->contractOf($data['client_id'])?->id] : [];
        }

        $contacts = Contact::where('email', $data['email'])->get(['id', 'client_id']);
        $clients = $contacts->pluck('client_id')->merge(Client::where('email', $data['email'])->pluck('id'))->unique();

        if ($clients->count() !== 1) {
            return [];
        }

        return ['client_id' => $clients->first(), 'contact_id' => $contacts->first()?->id, 'contract_id' => $this->contractOf($clients->first())?->id];
    }
}
