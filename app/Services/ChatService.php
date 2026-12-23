<?php

namespace App\Services;

use App\Events\ChannelActivity;
use App\Models\Attachment;
use App\Models\Channel;
use App\Models\Draft;
use App\Models\LeaveRequest;
use App\Models\Meeting;
use App\Models\Message;
use App\Models\Project;
use App\Models\SavedMessage;
use App\Models\ScheduledMessage;
use App\Models\Task;
use App\Models\User;
use App\Models\UserGroup;
use App\Notifications\OfficeNotification;
use App\Support\Mentions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Sending and showing chat messages, whoever or whatever they come from. */
class ChatService
{
    public const PAGE = 40;

    /** The ones offered first. Any other emoji works too. */
    public const EMOJI = ['👍', '❤️', '😂', '🎉', '👀', '✅', '🙏', '🔥'];

    /**
     * @param  array<string, mixed>  $extra  Other columns, such as bot_name or call_id.
     * @param  list<UploadedFile>  $files
     */
    public function send(Channel $channel, User $from, string $body, ?int $parentId = null, array $files = [], array $extra = []): Message
    {
        // A form with files turns every new line into two characters.
        $body = str_replace("\r\n", "\n", $body);

        [$message, $mentioned] = DB::transaction(function () use ($channel, $from, $body, $parentId, $files, $extra) {
            $message = $channel->messages()->create([...$extra, 'user_id' => $from->id, 'parent_id' => $parentId, 'body' => mb_substr(trim($body), 0, 8000)]);

            foreach ($files as $file) {
                $message->attach($file, $from->id);
            }

            if (! isset($extra['bot_name'])) {
                $parentId
                    ? $this->readThread($from, $parentId, $message->id)
                    : $channel->members()->updateExistingPivot($from->id, ['last_read_id' => $message->id]);
            }

            return [$message, $this->syncMentions($message, $channel)];
        });

        $this->broadcast($message, 'created');
        $this->notifyPeople($message, $channel, $mentioned, $from);

        return $message;
    }

    /** Sends a message that was planned for later, once. */
    public function deliver(ScheduledMessage $later): void
    {
        DB::transaction(function () use ($later) {
            // The lock keeps "Send now" and the scheduler from both sending it.
            if (! $locked = ScheduledMessage::with('user', 'channel')->lockForUpdate()->find($later->id)) {
                return;
            }

            $gone = $locked->parent_id && Message::whereKey($locked->parent_id)->doesntExist();
            $files = $locked->attachments()->pluck('id');
            $message = $this->send($locked->channel, $locked->user, $locked->body, $gone ? null : $locked->parent_id);
            Attachment::whereKey($files)->update(['attachable_type' => $message->getMorphClass(), 'attachable_id' => $message->id]);
            $locked->delete();
        });
    }

    /** Only ids leave the server here. See ChannelActivity. */
    public function broadcast(Message $message, string $action): void
    {
        $ids = DB::table('channel_user')->where('channel_id', $message->channel_id)->pluck('user_id')->all();
        DB::afterCommit(fn () => broadcast(new ChannelActivity($message, $action, $ids)));
    }

    public function readThread(User $user, int $rootId, int $messageId): void
    {
        DB::table('thread_reads')->upsert([['user_id' => $user->id, 'message_id' => $rootId, 'last_read_id' => $messageId]], ['user_id', 'message_id'], ['last_read_id']);
    }

    /** Matches "@Full Name" and "@group" against channel members. "@channel" reaches everyone, "@here" those who are around. */
    public function syncMentions(Message $message, Channel $channel): Collection
    {
        $body = mb_strtolower($message->body);

        if (! str_contains($body, '@')) {
            $message->mentioned()->detach();

            return collect();
        }

        $members = $channel->members()->when($message->bot_name === null, fn ($q) => $q->whereKeyNot($message->user_id))->get();
        $groups = UserGroup::with('members:id')->get()->filter(fn (UserGroup $g) => Mentions::has($body, $g->handle))->flatMap(fn (UserGroup $g) => $g->members->pluck('id'));
        $people = match (true) {
            Mentions::has($body, 'channel') => $members,
            default => Mentions::in($body, $members)
                ->merge($members->whereIn('id', $groups))
                ->merge(Mentions::has($body, 'here') ? $members->filter(fn (User $u) => Cache::has("seen:{$u->id}")) : [])
                ->unique('id'),
        };
        $message->mentioned()->sync($people->pluck('id'));

        return $people->values();
    }

    private function notifyPeople(Message $message, Channel $channel, Collection $mentioned, User $from): void
    {
        $isDm = $channel->type === 'dm';
        $members = $channel->members()->whereNull('deactivated_at')->when($message->bot_name === null, fn ($q) => $q->whereKeyNot($from->id))->get();
        // A reply also reaches whoever started the thread or wrote in it.
        $inThread = $message->parent_id
            ? Message::where('id', $message->parent_id)->orWhere('parent_id', $message->parent_id)->whereKeyNot($message->id)->pluck('user_id')
            : collect();

        foreach ($members as $person) {
            $level = $person->pivot->notify ?? ($isDm ? 'all' : 'mentions');

            if ($person->pivot->muted && $level === 'all') {
                $level = 'mentions';
            }

            $forThem = $mentioned->contains('id', $person->id) || $inThread->contains($person->id);

            if ($level === 'nothing' || ($level === 'mentions' && ! $forThem)) {
                continue;
            }

            // Email only people who are away, at most once per half hour per conversation.
            $mail = ! $person->isQuiet() && ! Cache::has("seen:{$person->id}") && Cache::add("chat-mail:{$channel->id}:{$person->id}", true, now()->addMinutes(30));
            $name = $message->bot_name ?? $from->name;
            $person->notify(new OfficeNotification(
                $isDm ? "Message from {$name}" : "{$name} in #{$channel->name}",
                mb_strimwidth($message->body ?: 'Sent a file', 0, 140, '…'),
                "/office/chat/{$channel->id}?message={$message->id}",
                $mail,
            ));
        }
    }

    public function query(): mixed
    {
        return Message::query()->with('user:id,name', 'attachments', 'reactions.user:id,name', 'call.present:id,name')->withCount('replies')->withMax('replies', 'created_at');
    }

    /** One message, freshly read, as the given person sees it. */
    public function fresh(Message $message, User $viewer): array
    {
        return $this->present($this->query()->whereKey($message->id)->get(), $viewer)->firstOrFail();
    }

    /** @param Collection<int, Message> $messages */
    public function present(Collection $messages, User $viewer): Collection
    {
        $saved = SavedMessage::where('user_id', $viewer->id)->whereNull('done_at')->whereIn('message_id', $messages->pluck('id'))->pluck('id', 'message_id');
        $links = $messages->mapWithKeys(fn (Message $m) => [$m->id => $this->taskIds($m->body)]);
        // A card shows only to people who may open the task.
        $tasks = $links->flatten()->isEmpty() ? collect() : Task::with('project:id,key,name', 'assignee:id,name')
            ->whereKey($links->flatten()->unique()->all())->whereHas('project', fn ($q) => $q->visibleTo($viewer))->get()->keyBy('id');

        return $messages->map(fn (Message $m) => [
            ...$m->only('id', 'channel_id', 'parent_id', 'body', 'edited_at', 'pinned_at', 'created_at', 'replies_count', 'replies_max_created_at', 'bot_name'),
            'user' => $m->user->only('id', 'name'),
            'attachments' => $m->attachments->map->only('id', 'name', 'mime', 'size'),
            'reactions' => $m->reactions->groupBy('emoji')->map(fn ($r, $emoji) => [
                'emoji' => $emoji, 'user_ids' => $r->pluck('user_id'), 'names' => $r->pluck('user.name'),
            ])->values(),
            'saved' => $saved->has($m->id),
            'tasks' => $links[$m->id]->map(fn ($id) => $tasks->get($id))->filter()->map(fn (Task $t) => [
                ...$t->only('id', 'title', 'status', 'priority', 'due_on'),
                'code' => "{$t->project->key}-{$t->number}", 'project' => $t->project->name, 'assignee' => $t->assignee?->only('id', 'name'),
            ])->values(),
            'call' => $m->call ? [
                'id' => $m->call->id, 'ended_at' => $m->call->ended_at, 'started_at' => $m->call->created_at,
                'people' => $m->call->ended_at ? [] : $m->call->present->map->only('id', 'name')->values(),
            ] : null,
        ])->values();
    }

    /** Tasks linked in a text, at most five. */
    private function taskIds(string $body): Collection
    {
        preg_match_all('~https?://([^/\s]+)/office/tasks/(\d+)~i', $body, $found, PREG_SET_ORDER);
        $ours = [parse_url((string) config('app.url'), PHP_URL_HOST), request()->getHost()];

        return collect($found)->filter(fn ($f) => in_array(explode(':', $f[1])[0], $ours, true))->map(fn ($f) => (int) $f[2])->unique()->take(5)->values();
    }

    /** What every chat page has around it: the list of conversations and the people. */
    public function frame(User $user): array
    {
        return [
            'channels' => fn () => $this->channelList($user),
            'threads_unread' => fn () => $this->unreadThreads($user),
            'shared' => fn () => $this->shared($user),
        ];
    }

    public function shared(User $user): array
    {
        return [
            'users' => User::options(),
            'groups' => UserGroup::orderBy('handle')->get(['id', 'handle', 'name']),
            'projects' => Project::visibleTo($user)->where('status', '!=', 'archived')->orderBy('name')->get(['id', 'name']),
            'statuses' => (object) $this->statuses(),
            'emoji' => self::EMOJI,
        ];
    }

    /** Everything the conversation on the screen needs. */
    public function conversation(Channel $channel, User $user, ?Message $focus = null): array
    {
        $channel->load('members:id,name,job_title');
        $mine = $channel->members->firstWhere('id', $user->id)?->pivot;
        $rootId = $focus?->parent_id ?? $focus?->id;
        $roots = fn () => $this->query()->where('channel_id', $channel->id)->whereNull('parent_id');

        if ($rootId) {
            // The message somebody opened, with a little of what was said before it.
            $start = $roots()->where('id', '<=', $rootId)->latest('id')->limit(15)->get()->min('id') ?? $rootId;
            $messages = $roots()->where('id', '>=', $start)->oldest('id')->limit(100)->get();
        } else {
            $messages = $roots()->latest('id')->limit(self::PAGE)->get()->reverse()->values();
        }

        return [
            'channel' => [
                ...$channel->only('id', 'topic', 'type', 'project_id', 'archived_at'),
                'name' => $this->displayName($channel, $user),
                'members' => $channel->members->map->only('id', 'name', 'job_title')->sortBy('name')->values(),
                'joined' => $mine !== null,
                'last_read_id' => $mine?->last_read_id,
                'notify' => $mine ? ($mine->notify ?? ($channel->type === 'dm' ? 'all' : 'mentions')) : null,
                'muted' => (bool) $mine?->muted,
                'can_manage' => $user->can('manage', $channel),
                'can_configure' => $user->can('configure', $channel),
            ],
            'messages' => $this->present($messages, $user),
            'older' => $messages->isNotEmpty() && $channel->messages()->whereNull('parent_id')->where('id', '<', $messages->first()->id)->exists(),
            'newer' => $messages->isNotEmpty() && $channel->messages()->whereNull('parent_id')->where('id', '>', $messages->last()->id)->exists(),
            'focus' => $focus ? ['id' => $focus->id, 'root_id' => $rootId, 'thread' => $focus->parent_id !== null || request()->boolean('thread')] : null,
            'drafts' => (object) Draft::where(['user_id' => $user->id, 'channel_id' => $channel->id])->pluck('body', 'parent_id')->all(),
        ];
    }

    public function displayName(Channel $channel, User $user): string
    {
        return $channel->type === 'dm'
            ? $channel->members->where('id', '!=', $user->id)->pluck('name')->join(', ')
            : (string) $channel->name;
    }

    public function channelList(User $user): Collection
    {
        // Replies have their own count under Threads.
        $unread = DB::table('messages')->join('channel_user as cu', fn ($j) => $j->on('cu.channel_id', 'messages.channel_id')->where('cu.user_id', $user->id))
            ->whereColumn('messages.id', '>', 'cu.last_read_id')->whereNull('messages.parent_id')->whereNull('messages.deleted_at')
            ->where(fn ($q) => $q->where('messages.user_id', '!=', $user->id)->orWhereNotNull('messages.bot_name'))
            ->groupBy('messages.channel_id')->selectRaw('messages.channel_id, count(*) as total')->pluck('total', 'channel_id');

        return Channel::visibleTo($user)->whereNull('archived_at')->with('members:id,name')->orderBy('name')->get()->map(function (Channel $c) use ($user, $unread) {
            $mine = $c->members->firstWhere('id', $user->id)?->pivot;

            return [
                ...$c->only('id', 'type', 'project_id'),
                'name' => $this->displayName($c, $user),
                'joined' => $mine !== null,
                'muted' => (bool) $mine?->muted,
                'unread' => (int) ($unread[$c->id] ?? 0),
                'user_ids' => $c->type === 'dm' ? $c->members->pluck('id')->reject($user->id)->values() : [],
            ];
        })->values();
    }

    /** Threads the user started, wrote in or was mentioned in. */
    public function threads(User $user): mixed
    {
        return Message::query()->whereNull('messages.parent_id')
            ->whereIn('messages.channel_id', DB::table('channel_user')->where('user_id', $user->id)->select('channel_id'))
            ->whereHas('replies')
            ->where(fn ($q) => $q->where('messages.user_id', $user->id)
                ->orWhereHas('replies', fn ($r) => $r->where('user_id', $user->id)->orWhereHas('mentioned', fn ($m) => $m->whereKey($user->id)))
                ->orWhereHas('mentioned', fn ($m) => $m->whereKey($user->id)));
    }

    public function unreadThreads(User $user): int
    {
        return $this->threads($user)
            ->leftJoin('thread_reads as tr', fn ($j) => $j->on('tr.message_id', 'messages.id')->where('tr.user_id', $user->id))
            ->whereHas('replies', fn ($r) => $r->where('user_id', '!=', $user->id)->whereRaw('id > coalesce(tr.last_read_id, 0)'))
            ->count('messages.id');
    }

    /**
     * What people are doing, by user id. A status set by hand comes before leave and meetings.
     *
     * @return array<int, array{emoji: ?string, text: ?string, until: mixed, quiet: bool}>
     */
    public function statuses(): array
    {
        $leave = LeaveRequest::where('status', 'approved')->whereDate('starts_on', '<=', today())->whereDate('ends_on', '>=', today())->get()->keyBy('user_id');
        $meetings = Meeting::with('attendees:id')->where('starts_at', '<=', now())->where('ends_at', '>', now())->get();
        $busy = [];

        foreach ($meetings as $meeting) {
            foreach ([...$meeting->attendees->pluck('id'), $meeting->organizer_id] as $id) {
                $busy[$id] = $meeting->ends_at;
            }
        }

        return User::active()->get(['id', 'status_emoji', 'status_text', 'status_until', 'dnd_until', 'quiet_from', 'quiet_to'])->mapWithKeys(function (User $u) use ($leave, $busy) {
            $own = ($u->status_text || $u->status_emoji) && ($u->status_until === null || $u->status_until->isFuture());
            $status = match (true) {
                $own => ['emoji' => $u->status_emoji ?? '💬', 'text' => $u->status_text, 'until' => $u->status_until],
                $leave->has($u->id) => ['emoji' => '🌴', 'text' => 'On leave', 'until' => $leave[$u->id]->ends_on->endOfDay()],
                isset($busy[$u->id]) => ['emoji' => '📅', 'text' => 'In a meeting', 'until' => $busy[$u->id]],
                default => ['emoji' => null, 'text' => null, 'until' => null],
            };

            return [$u->id => [...$status, 'quiet' => $u->isQuiet()]];
        })->filter(fn ($s) => $s['emoji'] || $s['quiet'])->all();
    }
}
