<?php

namespace App\Http\Controllers\Office;

use App\Events\ChannelActivity;
use App\Http\Controllers\Controller;
use App\Models\Channel;
use App\Models\Message;
use App\Models\Project;
use App\Models\User;
use App\Notifications\OfficeNotification;
use App\Services\TaskService;
use App\Support\Mentions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ChatController extends Controller
{
    private const PAGE = 40;

    public const EMOJI = ['👍', '❤️', '😂', '🎉', '👀', '✅', '🙏', '🔥'];

    public function index(Request $request): RedirectResponse|Response
    {
        $first = Channel::whereHas('members', fn ($q) => $q->whereKey($request->user()->id))->whereNull('archived_at')->oldest('id')->first();

        return $first && ! $request->boolean('list') ? redirect("/office/chat/{$first->id}") : $this->page($request, null);
    }

    public function show(Request $request, Channel $channel): Response
    {
        $this->authorize('view', $channel);

        return $this->page($request, $channel);
    }

    private function page(Request $request, ?Channel $channel): Response
    {
        $user = $request->user();

        return Inertia::render('office/chat', [
            'channels' => fn () => $this->channelList($user),
            'channel' => $channel ? [
                ...$channel->only('id', 'topic', 'type', 'project_id', 'archived_at'),
                'name' => $this->displayName($channel->load('members:id,name,job_title'), $user),
                'members' => $channel->members->map->only('id', 'name', 'job_title')->sortBy('name')->values(),
                'joined' => $channel->members->contains($user),
                'can_manage' => $user->can('manage', $channel),
            ] : null,
            'messages' => $channel ? $this->history($channel, null, null) : [],
            'users' => User::options(),
            'projects' => Project::visibleTo($user)->where('status', '!=', 'archived')->orderBy('name')->get(['id', 'name']),
            'emoji' => self::EMOJI,
        ]);
    }

    public function messages(Request $request, Channel $channel): JsonResponse
    {
        $this->authorize('view', $channel);
        $data = $request->validate(['before' => ['nullable', 'integer'], 'parent' => ['nullable', 'integer'], 'pinned' => ['nullable', 'boolean']]);

        if ($request->boolean('pinned')) {
            return response()->json($this->query($channel)->whereNotNull('pinned_at')->latest('pinned_at')->limit(100)->get()->map($this->present(...)));
        }

        return response()->json($this->history($channel, $data['before'] ?? null, $data['parent'] ?? null));
    }

    public function message(Message $message): JsonResponse
    {
        $this->authorize('view', $message->channel);

        return response()->json($this->fresh($message));
    }

    public function store(Request $request, Channel $channel): JsonResponse
    {
        $this->authorize('post', $channel);
        $data = $request->validate([
            'body' => ['nullable', 'required_without:files', 'string', 'max:8000'],
            'parent_id' => ['nullable', Rule::exists('messages', 'id')->where('channel_id', $channel->id)->whereNull('parent_id')->whereNull('deleted_at')],
            'files' => ['array', 'max:10'],
            'files.*' => ['file', 'max:'.config('office.max_upload_kb')],
        ]);
        $user = $request->user();

        [$message, $mentioned] = DB::transaction(function () use ($channel, $data, $request, $user) {
            $message = $channel->messages()->create(['user_id' => $user->id, 'parent_id' => $data['parent_id'] ?? null, 'body' => trim($data['body'] ?? '')]);

            foreach ($request->file('files', []) as $file) {
                $message->attach($file, $user->id);
            }

            $mentioned = $this->syncMentions($message, $channel);
            $channel->members()->updateExistingPivot($user->id, ['last_read_id' => $message->id]);

            return [$message, $mentioned];
        });

        $this->broadcast($message, 'created');
        $this->notifyPeople($message, $channel, $mentioned, $user);

        return response()->json($this->fresh($message), 201);
    }

    public function update(Request $request, Message $message): JsonResponse
    {
        $this->authorize('post', $message->channel);
        abort_unless($message->user_id === $request->user()->id, 403);
        $message->update([...$request->validate(['body' => ['required', 'string', 'max:8000']]), 'edited_at' => now()]);
        $this->syncMentions($message, $message->channel);
        $this->broadcast($message, 'updated');

        return response()->json($this->fresh($message));
    }

    public function destroy(Request $request, Message $message): JsonResponse
    {
        $this->authorize('view', $message->channel);
        abort_unless($message->user_id === $request->user()->id || $request->user()->hasRole('Admin'), 403);
        AttachmentController::purge($message);
        $message->update(['pinned_at' => null]);
        $message->delete();
        $this->broadcast($message, 'deleted');

        return response()->json(['ok' => true]);
    }

    public function react(Request $request, Message $message): JsonResponse
    {
        $this->authorize('post', $message->channel);
        $key = [...$request->validate(['emoji' => ['required', Rule::in(self::EMOJI)]]), 'user_id' => $request->user()->id];

        if (! $message->reactions()->where($key)->delete()) {
            $message->reactions()->firstOrCreate($key);
        }

        $this->broadcast($message, 'updated');

        return response()->json($this->fresh($message));
    }

    public function pin(Message $message): JsonResponse
    {
        $this->authorize('post', $message->channel);
        $message->update(['pinned_at' => $message->pinned_at ? null : now()]);
        $this->broadcast($message, 'updated');

        return response()->json($this->fresh($message));
    }

    public function read(Request $request, Channel $channel): JsonResponse
    {
        $this->authorize('view', $channel);
        DB::table('channel_user')->where(['channel_id' => $channel->id, 'user_id' => $request->user()->id])
            ->update(['last_read_id' => (int) $channel->messages()->withTrashed()->max('id')]);

        return response()->json(['ok' => true]);
    }

    public function search(Request $request): JsonResponse
    {
        $q = $request->validate(['q' => ['required', 'string', 'min:2', 'max:100']])['q'];
        // Drop boolean-mode operators so input is always treated as plain words.
        $terms = collect(preg_split('/[^\p{L}\p{N}_]+/u', $q, -1, PREG_SPLIT_NO_EMPTY))->map(fn ($w) => "+{$w}*")->implode(' ');

        if ($terms === '') {
            return response()->json([]);
        }

        $user = $request->user();
        $found = Message::with('user:id,name', 'channel.members:id,name')
            ->whereIn('channel_id', Channel::visibleTo($user)->select('id'))
            ->whereFullText('body', $terms, ['mode' => 'boolean'])
            ->latest('id')->limit(40)->get();

        return response()->json($found->map(fn (Message $m) => [
            ...$m->only('id', 'channel_id', 'parent_id', 'body', 'created_at'),
            'user' => $m->user->name,
            'channel' => $this->displayName($m->channel, $user),
        ]));
    }

    public function storeChannel(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9][a-z0-9-]*$/', Rule::unique('channels')],
            'topic' => ['nullable', 'string', 'max:255'],
            'type' => ['required', Rule::in(['public', 'private'])],
            'member_ids' => ['array'],
            'member_ids.*' => [$this->activeUser()],
        ], ['name.regex' => 'Use lowercase letters, numbers and dashes.']);

        $channel = DB::transaction(function () use ($data, $request) {
            $channel = Channel::create(['name' => $data['name'], 'topic' => $data['topic'] ?? null, 'type' => $data['type'], 'created_by' => $request->user()->id]);
            $channel->members()->sync(array_unique([...array_map('intval', $data['member_ids'] ?? []), $request->user()->id]));

            return $channel;
        });

        return $this->done('Channel created.', "/office/chat/{$channel->id}");
    }

    public function direct(Request $request): RedirectResponse
    {
        $ids = $request->validate(['user_ids' => ['required', 'array', 'min:1', 'max:8'], 'user_ids.*' => [$this->activeUser()]])['user_ids'];
        $ids = collect($ids)->map(fn ($id) => (int) $id)->push($request->user()->id)->unique()->sort()->values();
        abort_if($ids->count() < 2, 422, 'Choose someone else to message.');

        $channel = DB::transaction(function () use ($ids, $request) {
            $channel = Channel::firstOrCreate(['dm_key' => $ids->implode('-')], ['type' => 'dm', 'created_by' => $request->user()->id]);
            $channel->members()->syncWithoutDetaching($ids);

            return $channel;
        });

        return redirect("/office/chat/{$channel->id}");
    }

    public function join(Request $request, Channel $channel): RedirectResponse
    {
        abort_unless($channel->type === 'public' && ! $channel->archived_at, 403);
        $channel->members()->syncWithoutDetaching([$request->user()->id => ['last_read_id' => (int) $channel->messages()->max('id')]]);

        return back();
    }

    public function leave(Request $request, Channel $channel): RedirectResponse
    {
        abort_if($channel->type === 'dm' || $channel->project_id, 403);
        $channel->members()->detach($request->user()->id);

        return redirect('/office/chat');
    }

    public function updateMembers(Request $request, Channel $channel): RedirectResponse
    {
        $this->authorize('manage', $channel);
        $ids = $request->validate(['member_ids' => ['present', 'array'], 'member_ids.*' => [$this->activeUser()]])['member_ids'];
        $channel->members()->sync(array_unique([...array_map('intval', $ids), $request->user()->id]));

        return $this->done('Members updated.');
    }

    public function archive(Channel $channel): RedirectResponse
    {
        $this->authorize('manage', $channel);
        $channel->update(['archived_at' => $channel->archived_at ? null : now()]);

        return $this->done($channel->archived_at ? 'Channel archived.' : 'Channel restored.');
    }

    public function toTask(Request $request, Message $message, TaskService $tasks): RedirectResponse
    {
        $this->authorize('view', $message->channel);
        $data = $request->validate(['project_id' => ['required', 'integer'], 'title' => ['required', 'string', 'max:255']]);
        $project = Project::findOrFail($data['project_id']);
        $this->authorize('contribute', $project);
        $task = $tasks->create($project, ['title' => $data['title'], 'description' => $message->body, 'message_id' => $message->id], $request->user()->id);

        return $this->done('Task created from message.', $task->url());
    }

    private function channelList(User $user): Collection
    {
        $unread = DB::table('messages')->join('channel_user as cu', fn ($j) => $j->on('cu.channel_id', 'messages.channel_id')->where('cu.user_id', $user->id))
            ->whereColumn('messages.id', '>', 'cu.last_read_id')->where('messages.user_id', '!=', $user->id)->whereNull('messages.deleted_at')
            ->groupBy('messages.channel_id')->selectRaw('messages.channel_id, count(*) as total')->pluck('total', 'channel_id');

        return Channel::visibleTo($user)->whereNull('archived_at')->with('members:id,name')->orderBy('name')->get()->map(fn (Channel $c) => [
            ...$c->only('id', 'type', 'project_id'),
            'name' => $this->displayName($c, $user),
            'joined' => $c->members->contains($user),
            'unread' => (int) ($unread[$c->id] ?? 0),
            'user_ids' => $c->type === 'dm' ? $c->members->pluck('id')->reject($user->id)->values() : [],
        ])->values();
    }

    private function displayName(Channel $channel, User $user): string
    {
        return $channel->type === 'dm'
            ? $channel->members->where('id', '!=', $user->id)->pluck('name')->join(', ')
            : (string) $channel->name;
    }

    private function query(Channel $channel): mixed
    {
        return $channel->messages()->with('user:id,name', 'attachments', 'reactions.user:id,name')->withCount('replies')->withMax('replies', 'created_at');
    }

    private function history(Channel $channel, ?int $before, ?int $parent): Collection
    {
        return $this->query($channel)->where('parent_id', $parent)
            ->when($before, fn ($q) => $q->where('id', '<', $before))
            ->latest('id')->limit($parent ? 500 : self::PAGE)->get()->reverse()->values()->map($this->present(...));
    }

    private function fresh(Message $message): array
    {
        return $this->present($this->query($message->channel)->findOrFail($message->id));
    }

    private function present(Message $m): array
    {
        return [
            ...$m->only('id', 'channel_id', 'parent_id', 'body', 'edited_at', 'pinned_at', 'created_at', 'replies_count', 'replies_max_created_at'),
            'user' => $m->user->only('id', 'name'),
            'attachments' => $m->attachments->map->only('id', 'name', 'mime', 'size'),
            'reactions' => $m->reactions->groupBy('emoji')->map(fn ($r, $emoji) => [
                'emoji' => $emoji, 'user_ids' => $r->pluck('user_id'), 'names' => $r->pluck('user.name'),
            ])->values(),
        ];
    }

    private function broadcast(Message $message, string $action): void
    {
        $ids = DB::table('channel_user')->where('channel_id', $message->channel_id)->pluck('user_id')->all();
        broadcast(new ChannelActivity($message, $action, $ids));
    }

    /** Matches "@Full Name" against channel members; "@channel" reaches everyone. */
    private function syncMentions(Message $message, Channel $channel): Collection
    {
        $body = mb_strtolower($message->body);

        if (! str_contains($body, '@')) {
            $message->mentioned()->detach();

            return collect();
        }

        $all = (bool) preg_match('/@channel\b/', $body);
        $people = $channel->members()->whereKeyNot($message->user_id)->get();
        $people = $all ? $people : Mentions::in($body, $people);
        $message->mentioned()->sync($people->pluck('id'));

        return $people->values();
    }

    private function notifyPeople(Message $message, Channel $channel, Collection $mentioned, User $from): void
    {
        $isDm = $channel->type === 'dm';
        $targets = $isDm ? $channel->members()->whereNull('deactivated_at')->whereKeyNot($from->id)->get() : $mentioned->whereNull('deactivated_at');

        // A thread reply also reaches whoever started the thread.
        if (! $isDm && $message->parent_id && $message->parent->user_id !== $from->id) {
            $targets = $targets->merge($channel->members()->whereNull('deactivated_at')->whereKey($message->parent->user_id)->get())->unique('id');
        }

        foreach ($targets as $person) {
            // Email only people who are away, at most once per half hour per conversation.
            $mail = ! Cache::has("seen:{$person->id}") && Cache::add("chat-mail:{$channel->id}:{$person->id}", true, now()->addMinutes(30));
            $person->notify(new OfficeNotification(
                $isDm ? "Message from {$from->name}" : "{$from->name} in #{$channel->name}",
                mb_strimwidth($message->body ?: 'Sent a file', 0, 140, '…'),
                "/office/chat/{$channel->id}",
                $mail,
            ));
        }
    }
}
