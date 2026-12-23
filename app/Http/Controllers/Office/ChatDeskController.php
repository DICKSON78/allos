<?php

namespace App\Http\Controllers\Office;

use App\Events\StatusChanged;
use App\Http\Controllers\Controller;
use App\Models\Channel;
use App\Models\Draft;
use App\Models\Message;
use App\Models\SavedMessage;
use App\Models\ScheduledMessage;
use App\Models\User;
use App\Models\UserGroup;
use App\Models\Webhook;
use App\Rules\EmojiRule;
use App\Services\ChatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The chat pages that are about me and not one conversation, and what I set up around it. */
class ChatDeskController extends Controller
{
    /** @var array<int, Channel> */
    private array $places = [];

    public function __construct(private ChatService $chat) {}

    /** @param array<string, mixed> $data */
    private function page(Request $request, string $view, array $data): Response
    {
        return Inertia::render('office/chat', [...$this->chat->frame($request->user()), 'view' => $view, ...$data]);
    }

    public function threads(Request $request): Response
    {
        $user = $request->user();
        $roots = $this->chat->threads($user)->withMax('replies', 'id')->orderByDesc('replies_max_id')->limit(40)->get();
        $read = DB::table('thread_reads')->where('user_id', $user->id)->pluck('last_read_id', 'message_id');
        $shown = $this->chat->present($this->chat->query()->with('channel.members:id,name')->whereKey($roots->pluck('id'))->get(), $user)->keyBy('id');
        $last = $this->chat->present($this->chat->query()->whereKey($roots->pluck('replies_max_id'))->get(), $user)->keyBy('parent_id');

        return $this->page($request, 'threads', ['threads' => $roots->map(fn (Message $m) => [
            'root' => $shown[$m->id],
            'last' => $last[$m->id] ?? null,
            'unread' => $m->replies()->where('user_id', '!=', $user->id)->where('id', '>', $read[$m->id] ?? 0)->count(),
            'channel' => $this->place($m->channel_id, $user),
        ])->values()]);
    }

    public function mentions(Request $request): Response
    {
        $user = $request->user();
        $found = $this->chat->query()->whereHas('mentioned', fn ($q) => $q->whereKey($user->id))
            ->whereIn('channel_id', Channel::visibleTo($user)->select('id'))->latest('id')->limit(60)->get();

        return $this->page($request, 'mentions', ['items' => $this->withPlaces($this->chat->present($found, $user), $user)]);
    }

    public function saved(Request $request): Response
    {
        $user = $request->user();
        $done = $request->boolean('done');
        $rows = SavedMessage::where('user_id', $user->id)->when($done, fn ($q) => $q->whereNotNull('done_at'), fn ($q) => $q->whereNull('done_at'))
            ->whereHas('message', fn ($q) => $q->whereIn('channel_id', Channel::visibleTo($user)->select('id')))
            ->orderByRaw('remind_at is null')->orderBy('remind_at')->latest('id')->limit(200)->get();
        $messages = $this->withPlaces($this->chat->present($this->chat->query()->whereKey($rows->pluck('message_id'))->get(), $user), $user)->keyBy('id');

        return $this->page($request, 'saved', ['done' => $done, 'items' => $rows->map(fn (SavedMessage $s) => [...$messages[$s->message_id], 'remind_at' => $s->remind_at, 'done_at' => $s->done_at])]);
    }

    public function drafts(Request $request): Response
    {
        $user = $request->user();

        return $this->page($request, 'drafts', [
            'drafts' => Draft::where('user_id', $user->id)->whereIn('channel_id', Channel::visibleTo($user)->select('id'))->latest('updated_at')->get()
                ->map(fn (Draft $d) => [...$d->only('id', 'channel_id', 'parent_id', 'body', 'updated_at'), 'channel' => $this->place($d->channel_id, $user)]),
            'scheduled' => ScheduledMessage::with('attachments:id,attachable_type,attachable_id,name')->where('user_id', $user->id)->orderBy('send_at')->get()
                ->map(fn (ScheduledMessage $s) => [...$s->only('id', 'channel_id', 'parent_id', 'body', 'send_at', 'problem'), 'files' => $s->attachments->pluck('name'), 'channel' => $this->place($s->channel_id, $user)]),
        ]);
    }

    public function browse(Request $request): Response
    {
        $user = $request->user();

        return $this->page($request, 'browse', ['all' => Channel::visibleTo($user)->where('type', '!=', 'dm')->with('project:id,owner_id')->withCount(['members' => fn ($q) => $q->whereNull('deactivated_at'), 'messages'])
            ->withExists(['members as joined' => fn ($q) => $q->whereKey($user->id)])->orderBy('name')->get()
            ->map(fn (Channel $c) => [...$c->only('id', 'name', 'topic', 'type', 'project_id', 'archived_at', 'members_count', 'messages_count'), 'joined' => (bool) $c->joined, 'can_manage' => $user->can('manage', $c)])]);
    }

    /** @return array{id: int, name: string, type: string} */
    private function place(int $channelId, User $user): array
    {
        $channel = $this->places[$channelId] ??= Channel::with('members:id,name')->findOrFail($channelId);

        return ['id' => $channel->id, 'name' => $this->chat->displayName($channel, $user), 'type' => $channel->type];
    }

    /** A time from the browser, in the time zone of the office. */
    private function moment(?string $value): ?Carbon
    {
        return $value ? Carbon::parse($value)->setTimezone(config('app.timezone')) : null;
    }

    private function withPlaces(mixed $messages, User $user): mixed
    {
        return $messages->map(fn (array $m) => [...$m, 'channel' => $this->place($m['channel_id'], $user)]);
    }

    // Saved messages and reminders

    public function save(Request $request, Message $message): JsonResponse
    {
        $this->authorize('view', $message->channel);
        $data = $request->validate(['remind_at' => ['nullable', 'date', 'after:now']]);
        SavedMessage::updateOrCreate(['user_id' => $request->user()->id, 'message_id' => $message->id], ['remind_at' => $this->moment($data['remind_at'] ?? null), 'done_at' => null]);

        return response()->json($this->chat->fresh($message, $request->user()));
    }

    public function unsave(Request $request, Message $message): JsonResponse
    {
        SavedMessage::where(['user_id' => $request->user()->id, 'message_id' => $message->id])->delete();

        return response()->json(['ok' => true]);
    }

    public function finishSaved(Request $request, Message $message): RedirectResponse
    {
        $saved = SavedMessage::where(['user_id' => $request->user()->id, 'message_id' => $message->id])->firstOrFail();
        $saved->update(['done_at' => $saved->done_at ? null : now(), 'remind_at' => null]);

        return $this->done($saved->done_at ? 'Moved to done.' : 'Back on the list.');
    }

    // Drafts and messages for later

    public function draft(Request $request, Channel $channel): JsonResponse
    {
        $this->authorize('post', $channel);
        $data = $request->validate(['body' => ['nullable', 'string', 'max:8000'], 'parent_id' => ['nullable', 'integer']]);
        $key = ['user_id' => $request->user()->id, 'channel_id' => $channel->id, 'parent_id' => $data['parent_id'] ?? 0];
        blank($data['body'] ?? null) ? Draft::where($key)->delete() : Draft::updateOrCreate($key, ['body' => $data['body']]);

        return response()->json(['ok' => true]);
    }

    public function destroyDraft(Request $request, Draft $draft): RedirectResponse
    {
        abort_unless($draft->user_id === $request->user()->id, 403);
        $draft->delete();

        return $this->done('Draft deleted.');
    }

    public function schedule(Request $request, Channel $channel): JsonResponse
    {
        $this->authorize('post', $channel);
        $data = $request->validate([
            'body' => ['nullable', 'required_without:files', 'string', 'max:8000'],
            'send_at' => ['required', 'date', 'after:now', 'before:+1 year'],
            'parent_id' => ['nullable', Rule::exists('messages', 'id')->where('channel_id', $channel->id)->whereNull('parent_id')->whereNull('deleted_at')],
            'files' => ['array', 'max:10'],
            'files.*' => ['file', 'max:'.config('office.max_upload_kb')],
        ]);
        $user = $request->user();
        DB::transaction(function () use ($request, $channel, $data, $user) {
            $later = ScheduledMessage::create(['user_id' => $user->id, 'channel_id' => $channel->id, 'parent_id' => $data['parent_id'] ?? null, 'body' => trim($data['body'] ?? ''), 'send_at' => $this->moment($data['send_at'])]);

            foreach ($request->file('files', []) as $file) {
                $later->attach($file, $user->id);
            }

            Draft::where(['user_id' => $user->id, 'channel_id' => $channel->id, 'parent_id' => $data['parent_id'] ?? 0])->delete();
        });

        return response()->json(['ok' => true], 201);
    }

    public function updateScheduled(Request $request, ScheduledMessage $scheduled): RedirectResponse
    {
        abort_unless($scheduled->user_id === $request->user()->id, 403);
        $data = $request->validate(['body' => ['nullable', Rule::requiredIf($scheduled->attachments()->doesntExist()), 'string', 'max:8000'], 'send_at' => ['required', 'date', 'after:now', 'before:+1 year']]);
        $scheduled->update(['body' => trim($data['body'] ?? ''), 'send_at' => $this->moment($data['send_at']), 'problem' => null]);

        return $this->done('The message was changed.');
    }

    public function sendScheduled(Request $request, ScheduledMessage $scheduled): RedirectResponse
    {
        abort_unless($scheduled->user_id === $request->user()->id, 403);
        $this->authorize('post', $scheduled->channel);
        $this->chat->deliver($scheduled);

        return $this->done('Message sent.');
    }

    public function destroyScheduled(Request $request, ScheduledMessage $scheduled): RedirectResponse
    {
        abort_unless($scheduled->user_id === $request->user()->id, 403);
        AttachmentController::purge($scheduled);
        $scheduled->delete();

        return $this->done('The message will not be sent.');
    }

    // My status

    public function status(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'status_emoji' => ['nullable', new EmojiRule],
            'status_text' => ['nullable', 'string', 'max:100'],
            'status_until' => ['nullable', 'date', 'after:now'],
        ]);
        $request->user()->update(['status_emoji' => null, 'status_text' => null, ...$data, 'status_until' => $this->moment($data['status_until'] ?? null)]);
        broadcast(new StatusChanged);

        return $this->done('Your status was changed.');
    }

    public function quiet(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'minutes' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:10080'],
            'quiet_from' => ['sometimes', 'nullable', 'date_format:H:i', 'required_with:quiet_to'],
            'quiet_to' => ['sometimes', 'nullable', 'date_format:H:i', 'required_with:quiet_from', 'different:quiet_from'],
        ]);

        if (array_key_exists('minutes', $data)) {
            $data['dnd_until'] = $data['minutes'] ? now()->addMinutes((int) $data['minutes']) : null;
            unset($data['minutes']);
        }

        $request->user()->update($data);
        broadcast(new StatusChanged);

        return $this->done('Notifications were changed.');
    }

    // Groups such as @developers

    public function groups(Request $request): Response
    {
        return $this->page($request, 'groups', [
            'all' => UserGroup::with('members:id,name')->orderBy('handle')->get(),
            'can_manage' => $request->user()->can('office.manage'),
        ]);
    }

    public function storeGroup(Request $request): RedirectResponse
    {
        $this->saveGroup($request, new UserGroup(['created_by' => $request->user()->id]));

        return $this->done('Group created.');
    }

    public function updateGroup(Request $request, UserGroup $group): RedirectResponse
    {
        $this->saveGroup($request, $group);

        return $this->done('Group updated.');
    }

    public function destroyGroup(UserGroup $group): RedirectResponse
    {
        $group->delete();

        return $this->done('Group deleted.');
    }

    private function saveGroup(Request $request, UserGroup $group): void
    {
        $data = $request->validate([
            'handle' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9][a-z0-9-]*$/', Rule::notIn(['channel', 'here']), Rule::unique('user_groups')->ignore($group)],
            'name' => ['required', 'string', 'max:100'],
            'member_ids' => ['required', 'array', 'min:1'],
            'member_ids.*' => [$this->activeUser()],
        ], ['handle.regex' => 'Use lowercase letters, numbers and dashes.', 'handle.not_in' => 'This word already has a meaning in the chat.']);
        DB::transaction(function () use ($group, $data) {
            $group->fill(['handle' => $data['handle'], 'name' => $data['name']])->save();
            $group->members()->sync($data['member_ids']);
        });
    }

    // Other apps that post into a channel

    public function apps(Request $request): Response
    {
        $user = $request->user();
        $channels = Channel::visibleTo($user)->where('type', '!=', 'dm')->whereNull('archived_at')->with('project')->orderBy('name')->get()->filter(fn (Channel $c) => $user->can('configure', $c));

        return $this->page($request, 'apps', [
            'all' => Webhook::with('user:id,name')->whereIn('channel_id', $channels->pluck('id'))->orderBy('name')->get()
                ->map(fn (Webhook $w) => [...$w->only('id', 'name', 'channel_id', 'last_used_at'), 'user' => $w->user->only('id', 'name'), 'channel' => $channels->firstWhere('id', $w->channel_id)->name, 'url' => url("/hooks/{$w->token}")]),
            'places' => $channels->map->only('id', 'name')->values(),
        ]);
    }

    public function storeApp(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:60'], 'channel_id' => ['required', 'integer']]);
        $this->authorize('configure', Channel::findOrFail($data['channel_id']));
        $token = Str::random(40);
        Webhook::create([...$data, 'user_id' => $request->user()->id, 'token' => $token, 'token_hash' => hash('sha256', $token)]);

        return $this->done('App connected. Copy its address into the other app.');
    }

    public function updateApp(Request $request, Webhook $webhook): RedirectResponse
    {
        $this->authorize('configure', $webhook->channel);
        $data = $request->validate(['name' => ['required', 'string', 'max:60'], 'channel_id' => ['required', 'integer']]);
        $this->authorize('configure', Channel::findOrFail($data['channel_id']));
        $webhook->update($data);

        return $this->done('App updated.');
    }

    /** The old address stops working at once. */
    public function renewApp(Webhook $webhook): RedirectResponse
    {
        $this->authorize('configure', $webhook->channel);
        $token = Str::random(40);
        $webhook->update(['token' => $token, 'token_hash' => hash('sha256', $token)]);

        return $this->done('The app has a new address.');
    }

    public function destroyApp(Webhook $webhook): RedirectResponse
    {
        $this->authorize('configure', $webhook->channel);
        $webhook->delete();

        return $this->done('App disconnected.');
    }
}
