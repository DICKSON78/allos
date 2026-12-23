<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\Channel;
use App\Models\Draft;
use App\Models\Message;
use App\Models\Project;
use App\Models\User;
use App\Rules\EmojiRule;
use App\Services\ChatService;
use App\Services\TaskService;
use App\Support\Mentions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ChatController extends Controller
{
    public function __construct(private ChatService $chat) {}

    public function index(Request $request): RedirectResponse|Response
    {
        $first = Channel::whereHas('members', fn ($q) => $q->whereKey($request->user()->id))->whereNull('archived_at')->oldest('id')->first();

        return $first && ! $request->boolean('list') ? redirect("/office/chat/{$first->id}") : Inertia::render('office/chat', $this->chat->frame($request->user()));
    }

    public function show(Request $request, Channel $channel): Response
    {
        $this->authorize('view', $channel);
        $focus = $request->integer('message') ? $channel->messages()->find($request->integer('message')) : null;

        return Inertia::render('office/chat', [...$this->chat->frame($request->user()), 'open' => $this->chat->conversation($channel, $request->user(), $focus)]);
    }

    /** The conversation alone, for the project page. */
    public function open(Request $request, Channel $channel): JsonResponse
    {
        $this->authorize('view', $channel);

        return response()->json([...$this->chat->conversation($channel, $request->user()), 'shared' => $this->chat->shared($request->user())]);
    }

    public function messages(Request $request, Channel $channel): JsonResponse
    {
        $this->authorize('view', $channel);
        $data = $request->validate(['before' => ['nullable', 'integer'], 'after' => ['nullable', 'integer'], 'parent' => ['nullable', 'integer'], 'pinned' => ['nullable', 'boolean']]);
        $query = $this->chat->query()->where('channel_id', $channel->id);

        if ($request->boolean('pinned')) {
            return response()->json($this->chat->present($query->whereNotNull('pinned_at')->latest('pinned_at')->limit(100)->get(), $request->user()));
        }

        $query->where('parent_id', $data['parent'] ?? null)->limit(isset($data['parent']) ? 500 : ChatService::PAGE);
        $found = isset($data['after'])
            ? $query->where('id', '>', $data['after'])->oldest('id')->get()
            : $query->when($data['before'] ?? null, fn ($q, $before) => $q->where('id', '<', $before))->latest('id')->get()->reverse();

        return response()->json($this->chat->present($found, $request->user()));
    }

    public function message(Request $request, Message $message): JsonResponse
    {
        $this->authorize('view', $message->channel);

        return response()->json($this->chat->fresh($message, $request->user()));
    }

    public function store(Request $request, Channel $channel): JsonResponse
    {
        $this->authorize('post', $channel);
        $data = $request->validate([
            'body' => ['nullable', 'required_without:files', 'string', 'max:8000'],
            'parent_id' => ['nullable', $this->rootIn($channel)],
            'files' => ['array', 'max:10'],
            'files.*' => ['file', 'max:'.config('office.max_upload_kb')],
        ]);
        $user = $request->user();
        $message = $this->chat->send($channel, $user, $data['body'] ?? '', isset($data['parent_id']) ? (int) $data['parent_id'] : null, $request->file('files', []));
        Draft::where(['user_id' => $user->id, 'channel_id' => $channel->id, 'parent_id' => $data['parent_id'] ?? 0])->delete();

        return response()->json($this->chat->fresh($message, $user), 201);
    }

    private function rootIn(Channel $channel): mixed
    {
        return Rule::exists('messages', 'id')->where('channel_id', $channel->id)->whereNull('parent_id')->whereNull('deleted_at');
    }

    public function update(Request $request, Message $message): JsonResponse
    {
        $this->authorize('post', $message->channel);
        abort_unless($message->user_id === $request->user()->id && ! $message->bot_name && ! $message->call_id, 403);
        $message->update([...$request->validate(['body' => ['required', 'string', 'max:8000']]), 'edited_at' => now()]);
        $this->chat->syncMentions($message, $message->channel);
        $this->chat->broadcast($message, 'updated');

        return response()->json($this->chat->fresh($message, $request->user()));
    }

    public function destroy(Request $request, Message $message): JsonResponse
    {
        $this->authorize('view', $message->channel);
        abort_unless($message->user_id === $request->user()->id || $request->user()->hasRole('Admin'), 403);
        AttachmentController::purge($message);
        $message->update(['pinned_at' => null]);
        $message->delete();
        $this->chat->broadcast($message, 'deleted');

        return response()->json(['ok' => true]);
    }

    public function react(Request $request, Message $message): JsonResponse
    {
        $this->authorize('post', $message->channel);
        $key = [...$request->validate(['emoji' => ['required', new EmojiRule]]), 'user_id' => $request->user()->id];

        if (! $message->reactions()->where($key)->delete()) {
            $message->reactions()->firstOrCreate($key);
        }

        $this->chat->broadcast($message, 'updated');

        return response()->json($this->chat->fresh($message, $request->user()));
    }

    public function pin(Request $request, Message $message): JsonResponse
    {
        $this->authorize('post', $message->channel);
        $message->update(['pinned_at' => $message->pinned_at ? null : now()]);
        $this->chat->broadcast($message, 'updated');

        return response()->json($this->chat->fresh($message, $request->user()));
    }

    public function read(Request $request, Channel $channel): JsonResponse
    {
        $this->authorize('view', $channel);
        DB::table('channel_user')->where(['channel_id' => $channel->id, 'user_id' => $request->user()->id])
            ->update(['last_read_id' => (int) $channel->messages()->withTrashed()->max('id')]);

        return response()->json(['ok' => true]);
    }

    public function readThread(Request $request, Message $message): JsonResponse
    {
        $this->authorize('view', $message->channel);
        abort_if($message->parent_id, 404);
        $this->chat->readThread($request->user(), $message->id, (int) $message->replies()->max('id'));

        return response()->json(['ok' => true]);
    }

    /** This message and everything after it count as new again. */
    public function unread(Request $request, Message $message): JsonResponse
    {
        $this->authorize('view', $message->channel);

        if ($message->parent_id) {
            $this->chat->readThread($request->user(), $message->parent_id, $message->id - 1);
        } else {
            DB::table('channel_user')->where(['channel_id' => $message->channel_id, 'user_id' => $request->user()->id])->update(['last_read_id' => $message->id - 1]);
        }

        return response()->json(['ok' => true]);
    }

    public function search(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'user_id' => ['nullable', 'integer'],
            'channel_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'files' => ['nullable', 'boolean'],
        ]);
        // Drop boolean-mode operators so input is always treated as plain words.
        $terms = collect(preg_split('/[^\p{L}\p{N}_]+/u', $data['q'] ?? '', -1, PREG_SPLIT_NO_EMPTY))->map(fn ($w) => "+{$w}*")->implode(' ');
        $filtered = $request->boolean('files') || array_filter([$data['user_id'] ?? null, $data['channel_id'] ?? null, $data['from'] ?? null, $data['to'] ?? null]);

        if (($terms === '' || mb_strlen($data['q']) < 2) && ! $filtered) {
            return response()->json([]);
        }

        $user = $request->user();
        $found = Message::with('user:id,name', 'channel.members:id,name', 'attachments:id,attachable_type,attachable_id,name')
            ->whereIn('channel_id', Channel::visibleTo($user)->select('id'))
            ->when($terms !== '', fn ($q) => $q->where(fn ($w) => $w->whereFullText('body', $terms, ['mode' => 'boolean'])
                ->orWhereIn('id', Attachment::where('attachable_type', Message::class)->where('name', 'like', '%'.addcslashes($data['q'], '%_\\').'%')->select('attachable_id'))))
            ->when($data['user_id'] ?? null, fn ($q, $id) => $q->where('user_id', $id)->whereNull('bot_name'))
            ->when($data['channel_id'] ?? null, fn ($q, $id) => $q->where('channel_id', $id))
            ->when($data['from'] ?? null, fn ($q, $day) => $q->whereDate('created_at', '>=', $day))
            ->when($data['to'] ?? null, fn ($q, $day) => $q->whereDate('created_at', '<=', $day))
            ->when($request->boolean('files'), fn ($q) => $q->has('attachments'))
            ->latest('id')->limit(40)->get();

        return response()->json($found->map(fn (Message $m) => [
            ...$m->only('id', 'channel_id', 'parent_id', 'body', 'created_at'),
            'user' => $m->bot_name ?? $m->user->name,
            'channel' => $this->chat->displayName($m->channel, $user),
            'files' => $m->attachments->pluck('name'),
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

    public function updateChannel(Request $request, Channel $channel): RedirectResponse
    {
        $this->authorize('configure', $channel);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9][a-z0-9-]*$/', Rule::unique('channels')->ignore($channel)],
            'topic' => ['nullable', 'string', 'max:255'],
        ], ['name.regex' => 'Use lowercase letters, numbers and dashes.']);
        $channel->update($data);

        if ($channel->wasChanged('name')) {
            $channel->post($request->user(), "Renamed this channel to #{$channel->name}");
        }

        return $this->done('Channel updated.');
    }

    /** Only an archived channel can go for good, so nobody loses a conversation with one click. */
    public function destroyChannel(Channel $channel): RedirectResponse
    {
        $this->authorize('manage', $channel);
        abort_unless($channel->archived_at, 422, 'Archive the channel first.');
        $files = Attachment::where('attachable_type', Message::class)->whereIn('attachable_id', $channel->messages()->withTrashed()->select('id'));
        $paths = $files->pluck('path')->all();
        DB::transaction(function () use ($files, $channel) {
            $files->delete();
            $channel->delete();
        });
        Storage::disk('local')->delete($paths);

        return $this->done('Channel deleted.', '/office/chat/browse');
    }

    /** How much this person wants to hear from the channel. */
    public function settings(Request $request, Channel $channel): RedirectResponse
    {
        $this->authorize('view', $channel);
        $data = $request->validate(['notify' => ['required', Rule::in(['all', 'mentions', 'nothing'])], 'muted' => ['required', 'boolean']]);
        $channel->members()->updateExistingPivot($request->user()->id, $data);

        return $this->done('Notifications for this conversation were changed.');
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

    /** "/task Write the report @Ana One" typed in a conversation. */
    public function task(Request $request, Channel $channel, TaskService $tasks): JsonResponse
    {
        $this->authorize('post', $channel);
        $data = $request->validate(['title' => ['required', 'string', 'max:255'], 'project_id' => ['nullable', 'integer'], 'due_on' => ['nullable', 'date'], 'parent_id' => ['nullable', $this->rootIn($channel)]]);
        $project = Project::find($data['project_id'] ?? $channel->project_id) ?? throw ValidationException::withMessages(['project_id' => 'Choose the project of this task.']);
        $this->authorize('contribute', $project);
        $user = $request->user();
        $assignee = Mentions::in($data['title'], $project->members()->whereNull('deactivated_at')->get())->sortByDesc(fn (User $u) => mb_strlen($u->name))->first();
        $title = trim(preg_replace('/\s+/', ' ', $assignee ? str_ireplace("@{$assignee->name}", '', $data['title']) : $data['title']));

        if ($title === '') {
            throw ValidationException::withMessages(['title' => 'Write what has to be done.']);
        }

        $task = $tasks->create($project, ['title' => $title, 'assignee_id' => $assignee?->id, 'due_on' => $data['due_on'] ?? null], $user->id);
        $message = $this->chat->send($channel, $user, 'New task: '.url($task->url()), isset($data['parent_id']) ? (int) $data['parent_id'] : null);
        $task->update(['message_id' => $message->id]);

        return response()->json($this->chat->fresh($message, $user), 201);
    }
}
